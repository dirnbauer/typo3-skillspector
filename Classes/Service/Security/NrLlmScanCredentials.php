<?php

declare(strict_types=1);

namespace Webconsulting\Skillspector\Service\Security;

use Netresearch\NrLlm\Domain\Repository\LlmConfigurationRepository;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Sources credentials for SkillSpector's LLM-assisted analysis from the LLM
 * connection already configured in nr_llm (the "LLM" backend module) — the same
 * provider, model and vault-stored key the extension's nr-llm runner uses. This
 * lets the SkillSpector scan reuse an existing OpenAI/Anthropic connection
 * instead of requiring separate SKILLSPECTOR_* env vars.
 *
 * The resolved values are returned as the environment variables SkillSpector
 * reads (SKILLSPECTOR_PROVIDER + the provider's key/base-url + optional
 * SKILLSPECTOR_MODEL); SkillspectorScanner passes them to the scan subprocess.
 * The decrypted key lives only in that returned array for the duration of one
 * scan — it is never persisted, logged or written into a report.
 *
 * nr_llm is a required dependency. Missing provider configuration or an
 * unavailable Vault key leaves the scanner in static-only mode.
 */
final readonly class NrLlmScanCredentials
{
    /**
     * nr_llm adapter types that speak the OpenAI wire protocol and therefore
     * map onto SkillSpector's `openai` provider (with the endpoint as
     * OPENAI_BASE_URL). Mirrors Netresearch\NrLlm\Domain\Model\AdapterType —
     * kept as plain strings so this class stays testable without nr_llm.
     *
     * @var list<string>
     */
    private const array OPENAI_COMPATIBLE = [
        'openai', 'openrouter', 'mistral', 'groq', 'together',
        'fireworks', 'perplexity', 'ollama', 'azure_openai', 'custom',
    ];

    public function __construct(
        private ?LlmConfigurationRepository $configurationRepository = null,
        private LoggerInterface $logger = new NullLogger(),
    ) {}

    /**
     * @return array<string, string>|null environment for a SkillSpector LLM scan,
     *   or null when nr_llm has no usable HTTP provider + key
     */
    public function resolve(): ?array
    {
        if ($this->configurationRepository === null) {
            return null;
        }

        try {
            $default = $this->configurationRepository->findDefault();
            $model = $default?->getLlmModel();
            $provider = $model?->getProvider();
            if ($model === null || $provider === null) {
                return null;
            }
            $apiKey = $provider->getDecryptedApiKey();
            if ($apiKey === '') {
                return null;
            }
            return self::mapEnv(
                $provider->getAdapterType(),
                $apiKey,
                $model->getModelId(),
                $provider->getEndpointUrl(),
            );
        } catch (\Throwable $exception) {
            $this->logger->warning('Failed to resolve nr_llm credentials for SkillSpector scan', [
                'exception' => $exception,
            ]);

            return null;
        }
    }

    /**
     * Maps an nr_llm adapter type to the environment variables SkillSpector
     * reads. OpenAI-compatible adapters all use SkillSpector's `openai`
     * provider with the endpoint as OPENAI_BASE_URL; adapters SkillSpector has
     * no HTTP provider for (e.g. Gemini in this build) yield null → static-only.
     *
     * Pure and side-effect free so it is unit-testable without nr_llm.
     *
     * @return array<string, string>|null
     */
    public static function mapEnv(string $adapterType, string $apiKey, string $modelId, string $endpointUrl): ?array
    {
        if ($apiKey === '') {
            return null;
        }

        if ($adapterType === 'anthropic') {
            $env = [
                'SKILLSPECTOR_PROVIDER' => 'anthropic',
                'ANTHROPIC_API_KEY' => $apiKey,
            ];
        } elseif (in_array($adapterType, self::OPENAI_COMPATIBLE, true)) {
            $env = [
                'SKILLSPECTOR_PROVIDER' => 'openai',
                'OPENAI_API_KEY' => $apiKey,
            ];
            if ($endpointUrl !== '') {
                $env['OPENAI_BASE_URL'] = $endpointUrl;
            }
        } else {
            // No SkillSpector HTTP provider for this adapter — stay static.
            return null;
        }

        if ($modelId !== '') {
            $env['SKILLSPECTOR_MODEL'] = $modelId;
        }
        return $env;
    }
}
