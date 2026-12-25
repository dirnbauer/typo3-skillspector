<?php

declare(strict_types=1);

namespace Webconsulting\Skillspector\Domain\Security;

/**
 * The full review report for one skill: security findings + the license
 * assessment + whether the skill ships code examples. Persisted as JSON on
 * tx_nrllm_skill.tx_skillspector_check_report and rendered in the inspector
 * module so a reviewer sees, per skill, exactly what to check. Purely advisory.
 *
 * The level and the per-severity counts are facts about the findings, so they
 * are derived once in the constructor rather than recomputed per reader.
 */
final readonly class SkillCheckReport
{
    /**
     * Highest advisory severity, for the list badge. Only a concrete danger
     * finding reaches DANGER; code-license and aggregate SkillSpector
     * recommendations can raise the level to WARNING. This never changes
     * skill state.
     */
    public Severity $level;

    /**
     * Finding counts per severity, so the review reads as evidence
     * (n danger / n warning / n info) rather than a single opaque verdict.
     *
     * @var array{danger: int, warning: int, info: int}
     */
    public array $severityCounts;

    /**
     * @param list<SkillCheckFinding> $findings
     */
    public function __construct(
        public array $findings,
        public LicenseAssessment $license,
        /** True when the imported body contains fenced code examples. */
        public bool $hasCode,
        public int $generatedAt,
        /** NVIDIA SkillSpector scan summary; null when the scan is disabled in the extension configuration. */
        public ?SkillspectorReport $skillspector = null,
    ) {
        $counts = ['danger' => 0, 'warning' => 0, 'info' => 0];
        $level = Severity::None;
        foreach ($findings as $finding) {
            $level = $level->max($finding->severity);
            match ($finding->severity) {
                Severity::Danger => $counts['danger']++,
                Severity::Warning => $counts['warning']++,
                Severity::Info => $counts['info']++,
                Severity::None => null,
            };
        }
        if ($hasCode && $license->isWarning()) {
            $level = $level->max(Severity::Warning);
        }

        $this->level = $level->max($skillspector?->levelFloor() ?? Severity::None);
        $this->severityCounts = $counts;
    }

    /**
     * @return array{generatedAt: int, hasCode: bool, level: string, severityCounts: array{danger: int, warning: int, info: int}, license: array<string, string>, findings: list<array<string, string>>, skillspector: array{status: string, score: int, severity: string, recommendation: string, version: string, llmUsed: bool, note: string}|null}
     */
    public function toArray(): array
    {
        return [
            'generatedAt' => $this->generatedAt,
            'hasCode' => $this->hasCode,
            'level' => $this->level->value,
            'severityCounts' => $this->severityCounts,
            'license' => $this->license->toArray(),
            'findings' => array_map(static fn(SkillCheckFinding $f): array => $f->toArray(), $this->findings),
            'skillspector' => $this->skillspector?->toArray(),
        ];
    }

    /**
     * Decodes and validates a stored JSON report from `tx_nrllm_skill.tx_skillspector_check_report`.
     *
     * Decodes with `associative: false` first so JSON objects (`\stdClass`) and
     * JSON arrays (`list`) stay distinct before converting to associative arrays.
     *
     * @return array{level: Severity, report: array<string, mixed>}
     * @throws \JsonException when the stored JSON is syntactically invalid
     * @throws \InvalidArgumentException when the decoded payload is not a valid report object or lacks a recognized severity level
     */
    public static function decodeStoredJson(string $rawJson): array
    {
        $decoded = json_decode($rawJson, false, 512, JSON_THROW_ON_ERROR);
        if (!$decoded instanceof \stdClass) {
            throw new \InvalidArgumentException('Stored SkillSpector report JSON must decode to a JSON object.', 1789776100);
        }

        $rawLevel = property_exists($decoded, 'level') ? $decoded->level : null;
        $level = is_string($rawLevel) ? Severity::tryFrom($rawLevel) : null;
        if ($level === null) {
            throw new \InvalidArgumentException('Stored SkillSpector report JSON is missing a recognized severity level.', 1789776101);
        }

        if (property_exists($decoded, 'findings')) {
            if (!is_array($decoded->findings)) {
                throw new \InvalidArgumentException('Stored SkillSpector report JSON "findings" must be a JSON array.', 1789776102);
            }
            foreach ($decoded->findings as $finding) {
                if (!$finding instanceof \stdClass) {
                    throw new \InvalidArgumentException('Stored SkillSpector report JSON "findings" entries must be JSON objects.', 1789776105);
                }
                $rawFindingSeverity = property_exists($finding, 'severity') ? $finding->severity : null;
                $findingSeverity = is_string($rawFindingSeverity) ? Severity::tryFrom($rawFindingSeverity) : null;
                if ($findingSeverity === null) {
                    throw new \InvalidArgumentException('Stored SkillSpector report JSON finding is missing a recognized severity.', 1789776106);
                }
                $level = $level->max($findingSeverity);
            }
        }
        if (property_exists($decoded, 'hasCode') && !is_bool($decoded->hasCode)) {
            throw new \InvalidArgumentException('Stored SkillSpector report JSON "hasCode" must be a boolean.', 1789776107);
        }
        $hasCode = ($decoded->hasCode ?? false) === true;

        $licenseStatus = LicenseStatus::Unknown;
        if (property_exists($decoded, 'license')) {
            if (!$decoded->license instanceof \stdClass) {
                throw new \InvalidArgumentException('Stored SkillSpector report JSON "license" must be a JSON object.', 1789776103);
            }
            if (property_exists($decoded->license, 'status')) {
                $parsedLicenseStatus = is_string($decoded->license->status) ? LicenseStatus::tryFrom($decoded->license->status) : null;
                if ($parsedLicenseStatus === null) {
                    throw new \InvalidArgumentException('Stored SkillSpector report JSON "license.status" is invalid.', 1789776108);
                }
                $licenseStatus = $parsedLicenseStatus;
            }
        }
        if ($hasCode && $licenseStatus !== LicenseStatus::Compatible) {
            $level = $level->max(Severity::Warning);
        }
        if (property_exists($decoded, 'skillspector') && $decoded->skillspector !== null) {
            if (!$decoded->skillspector instanceof \stdClass) {
                throw new \InvalidArgumentException('Stored SkillSpector report JSON "skillspector" must be a JSON object or null.', 1789776104);
            }
            if (property_exists($decoded->skillspector, 'recommendation')) {
                if (!is_string($decoded->skillspector->recommendation)) {
                    throw new \InvalidArgumentException('Stored SkillSpector report JSON "skillspector.recommendation" must be a string.', 1789776109);
                }
                if (in_array(
                    strtoupper($decoded->skillspector->recommendation),
                    [SkillspectorReport::RECOMMENDATION_DO_NOT_INSTALL, SkillspectorReport::RECOMMENDATION_CAUTION],
                    true,
                )) {
                    $level = $level->max(Severity::Warning);
                }
            }
        }

        $report = self::objectToArray($decoded);
        $report['level'] = $level->value;

        return [
            'level' => $level,
            'report' => $report,
        ];
    }

    /**
     * Minimum fallback severity when a stored report JSON is corrupt or structurally invalid:
     * never renders as Clean (`none`) or `info`, while preserving `danger`.
     */
    public static function fallbackSeverityForInvalidReport(?Severity $storedLevel): Severity
    {
        return Severity::Warning->max($storedLevel ?? Severity::Warning);
    }

    /**
     * @return array<string, mixed>
     */
    private static function objectToArray(\stdClass $object): array
    {
        $result = [];
        foreach (get_object_vars($object) as $key => $value) {
            $result[(string)$key] = self::normalizeJsonValue($value);
        }

        return $result;
    }

    private static function normalizeJsonValue(mixed $value): mixed
    {
        if ($value instanceof \stdClass) {
            return self::objectToArray($value);
        }
        if (is_array($value)) {
            return array_map(self::normalizeJsonValue(...), $value);
        }

        return $value;
    }
}
