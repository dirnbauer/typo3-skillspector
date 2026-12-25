<?php

declare(strict_types=1);

namespace Webconsulting\Skillspector\Tests\Unit\Service\Security;

use Netresearch\NrLlm\Domain\Repository\LlmConfigurationRepository;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Webconsulting\Skillspector\Service\Security\NrLlmScanCredentials;

final class NrLlmScanCredentialsTest extends TestCase
{
    public function testOpenAiAdapterMapsToOpenAiProviderWithModelAndBaseUrl(): void
    {
        $env = NrLlmScanCredentials::mapEnv('openai', 'sk-test-123', 'gpt-5.6-terra', 'https://api.openai.com/v1');

        self::assertSame([
            'SKILLSPECTOR_PROVIDER' => 'openai',
            'OPENAI_API_KEY' => 'sk-test-123',
            'OPENAI_BASE_URL' => 'https://api.openai.com/v1',
            'SKILLSPECTOR_MODEL' => 'gpt-5.6-terra',
        ], $env);
    }

    public function testAnthropicAdapterMapsToAnthropicProviderWithoutBaseUrl(): void
    {
        $env = NrLlmScanCredentials::mapEnv('anthropic', 'sk-ant-xyz', 'claude-sonnet-4-6', 'https://api.anthropic.com');

        self::assertSame([
            'SKILLSPECTOR_PROVIDER' => 'anthropic',
            'ANTHROPIC_API_KEY' => 'sk-ant-xyz',
            'SKILLSPECTOR_MODEL' => 'claude-sonnet-4-6',
        ], $env);
    }

    public function testOpenAiCompatibleAdapterUsesOpenAiProviderWithCustomEndpoint(): void
    {
        $env = NrLlmScanCredentials::mapEnv('openrouter', 'key', 'some-model', 'https://host.example/v1');

        self::assertSame([
            'SKILLSPECTOR_PROVIDER' => 'openai',
            'OPENAI_API_KEY' => 'key',
            'OPENAI_BASE_URL' => 'https://host.example/v1',
            'SKILLSPECTOR_MODEL' => 'some-model',
        ], $env);
    }

    public function testEndpointAndModelAreOmittedWhenEmpty(): void
    {
        self::assertSame(
            ['SKILLSPECTOR_PROVIDER' => 'openai', 'OPENAI_API_KEY' => 'key'],
            NrLlmScanCredentials::mapEnv('openai', 'key', '', ''),
        );
    }

    public function testUnknownAdapterOrEmptyKeyYieldsNull(): void
    {
        // Gemini has no HTTP provider in this SkillSpector build → static-only.
        self::assertNull(NrLlmScanCredentials::mapEnv('gemini', 'key', 'gemini-2', ''));
        self::assertNull(NrLlmScanCredentials::mapEnv('', 'key', 'm', ''));
        self::assertNull(NrLlmScanCredentials::mapEnv('openai', '', 'm', 'https://api.openai.com/v1'));
    }

    public function testResolveReturnsNullWhenRepositoryIsUnavailable(): void
    {
        self::assertNull((new NrLlmScanCredentials())->resolve());
    }

    public function testResolveLogsWarningAndReturnsNullWhenRepositoryThrows(): void
    {
        $exception = new \RuntimeException('Vault unreachable');
        $repository = self::createStub(LlmConfigurationRepository::class);
        $repository->method('findDefault')->willThrowException($exception);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('warning')
            ->with(
                'Failed to resolve nr_llm credentials for SkillSpector scan',
                self::identicalTo(['exception' => $exception]),
            );

        self::assertNull((new NrLlmScanCredentials($repository, $logger))->resolve());
    }
}
