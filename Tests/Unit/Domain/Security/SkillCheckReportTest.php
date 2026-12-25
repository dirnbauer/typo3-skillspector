<?php

declare(strict_types=1);

namespace Webconsulting\Skillspector\Tests\Unit\Domain\Security;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Webconsulting\Skillspector\Domain\Security\LicenseAssessment;
use Webconsulting\Skillspector\Domain\Security\LicenseStatus;
use Webconsulting\Skillspector\Domain\Security\Severity;
use Webconsulting\Skillspector\Domain\Security\SkillCheckFinding;
use Webconsulting\Skillspector\Domain\Security\SkillCheckReport;
use Webconsulting\Skillspector\Domain\Security\SkillspectorReport;

final class SkillCheckReportTest extends TestCase
{
    private static function compatibleLicense(): LicenseAssessment
    {
        return new LicenseAssessment('MIT', 'MIT', LicenseStatus::Compatible, 'ok', '');
    }

    private static function finding(Severity $severity): SkillCheckFinding
    {
        return new SkillCheckFinding('rule', $severity, 'Category', 'body', 'L1: x', 'check it');
    }

    private static function spector(string $recommendation): SkillspectorReport
    {
        $json = (string)json_encode([
            'risk_assessment' => ['score' => 80, 'severity' => 'HIGH', 'recommendation' => $recommendation],
            'metadata' => ['skillspector_version' => '1.0.0'],
        ]);
        return SkillspectorReport::fromScanOutput($json);
    }

    public function testLevelIsNoneWithoutFindingsAndWithoutSkillspector(): void
    {
        $report = new SkillCheckReport([], self::compatibleLicense(), false, 1_000);

        self::assertSame(Severity::None, $report->level);
    }

    public function testDoNotInstallWithoutADangerFindingIsWarningNotDanger(): void
    {
        // An aggregate recommendation must not be presented as concrete danger.
        $report = new SkillCheckReport(
            [self::finding(Severity::Warning), self::finding(Severity::Warning)],
            self::compatibleLicense(),
            false,
            1_000,
            self::spector('DO_NOT_INSTALL'),
        );

        self::assertSame(Severity::Warning, $report->level);
    }

    public function testDangerSeverityFindingReachesDangerAndKeepsItsEvidence(): void
    {
        $danger = self::finding(Severity::Danger);
        $report = new SkillCheckReport(
            [self::finding(Severity::Warning), $danger],
            self::compatibleLicense(),
            false,
            1_000,
            self::spector('DO_NOT_INSTALL'),
        );

        self::assertSame(Severity::Danger, $report->level);
        self::assertContains($danger->toArray(), $report->toArray()['findings']);
    }

    public function testCautionVerdictRaisesTheLevelToWarning(): void
    {
        $report = new SkillCheckReport([], self::compatibleLicense(), false, 1_000, self::spector('CAUTION'));

        self::assertSame(Severity::Warning, $report->level);
    }

    public function testSafeVerdictNeverLowersADangerFinding(): void
    {
        $report = new SkillCheckReport([self::finding(Severity::Danger)], self::compatibleLicense(), false, 1_000, self::spector('SAFE'));

        self::assertSame(Severity::Danger, $report->level);
    }

    public function testFailedScanNeverRaisesTheLevel(): void
    {
        $report = new SkillCheckReport([], self::compatibleLicense(), false, 1_000, SkillspectorReport::error('boom'));

        self::assertSame(Severity::None, $report->level);
    }

    public function testSeverityCountsTallyEachSeverity(): void
    {
        $report = new SkillCheckReport(
            [self::finding(Severity::Danger), self::finding(Severity::Warning), self::finding(Severity::Warning), self::finding(Severity::Info)],
            self::compatibleLicense(),
            false,
            1_000,
        );

        self::assertSame(['danger' => 1, 'warning' => 2, 'info' => 1], $report->severityCounts);
    }

    public function testDecodeStoredJsonAcceptsValidSerializedReport(): void
    {
        $report = new SkillCheckReport([self::finding(Severity::Danger)], self::compatibleLicense(), false, 1_000);
        $decoded = SkillCheckReport::decodeStoredJson(json_encode($report->toArray(), JSON_THROW_ON_ERROR));

        self::assertSame(Severity::Danger, $decoded['level']);
        self::assertCount(1, is_array($decoded['report']['findings'] ?? null) ? $decoded['report']['findings'] : []);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidStoredReportJsonProvider(): iterable
    {
        yield 'missing level key' => ['{"findings":[]}'];
        yield 'unrecognized level string' => ['{"level":"critical","findings":[]}'];
        yield 'non-string level' => ['{"level":42}'];
        yield 'empty json object' => ['{}'];
        yield 'json list instead of object' => ['["danger"]'];
        yield 'scalar json value' => ['"danger"'];
        yield 'non-array findings' => ['{"level":"none","findings":"bad"}'];
        yield 'findings object instead of list' => ['{"level":"none","findings":{"severity":"danger"}}'];
        yield 'findings entry not an object' => ['{"level":"none","findings":["danger"]}'];
        yield 'findings entry missing severity' => ['{"level":"none","findings":[{"rule":"r1"}]}'];
        yield 'findings entry unrecognized severity' => ['{"level":"none","findings":[{"severity":"critical"}]}'];
        yield 'non-object license string' => ['{"level":"none","license":"MIT"}'];
        yield 'license list instead of object' => ['{"level":"none","license":[1]}'];
        yield 'invalid license status' => ['{"level":"none","hasCode":true,"license":{"status":"bogus"}}'];
        yield 'non-bool hasCode' => ['{"level":"none","hasCode":"yes"}'];
        yield 'invalid skillspector payload' => ['{"level":"none","skillspector":"ok"}'];
        yield 'skillspector list instead of object' => ['{"level":"none","skillspector":[1]}'];
        yield 'non-string skillspector recommendation' => ['{"level":"none","skillspector":{"recommendation":1}}'];
    }

    #[DataProvider('invalidStoredReportJsonProvider')]
    public function testDecodeStoredJsonRejectsStructurallyInvalidOrUnknownLevelPayloads(string $json): void
    {
        $this->expectException(\InvalidArgumentException::class);

        SkillCheckReport::decodeStoredJson($json);
    }

    public function testDecodeStoredJsonEnforcesHighestFindingSeverityAsMinimumLevel(): void
    {
        $decoded = SkillCheckReport::decodeStoredJson('{"level":"none","findings":[{"severity":"danger"}]}');

        self::assertSame(Severity::Danger, $decoded['level']);
        self::assertSame('danger', $decoded['report']['level']);
    }

    public function testDecodeStoredJsonEnforcesSkillspectorRecommendationAndLicenseFloors(): void
    {
        $byRecommendation = SkillCheckReport::decodeStoredJson(
            '{"level":"none","skillspector":{"status":"ok","recommendation":"DO_NOT_INSTALL"}}',
        );
        self::assertSame(Severity::Warning, $byRecommendation['level']);
        self::assertSame('warning', $byRecommendation['report']['level']);

        $byCaution = SkillCheckReport::decodeStoredJson(
            '{"level":"none","skillspector":{"status":"ok","recommendation":"CAUTION"}}',
        );
        self::assertSame(Severity::Warning, $byCaution['level']);
        self::assertSame('warning', $byCaution['report']['level']);

        $byLicense = SkillCheckReport::decodeStoredJson(
            '{"level":"none","hasCode":true,"license":{"status":"incompatible"}}',
        );
        self::assertSame(Severity::Warning, $byLicense['level']);
        self::assertSame('warning', $byLicense['report']['level']);

        $byMissingLicenseStatus = SkillCheckReport::decodeStoredJson(
            '{"level":"none","hasCode":true,"license":{"declared":"MIT"}}',
        );
        self::assertSame(Severity::Warning, $byMissingLicenseStatus['level']);
        self::assertSame('warning', $byMissingLicenseStatus['report']['level']);
    }

    public function testDecodeStoredJsonThrowsJsonExceptionOnSyntaxError(): void
    {
        $this->expectException(\JsonException::class);

        SkillCheckReport::decodeStoredJson('{not-valid-json');
    }

    public function testFallbackSeverityForInvalidReportNeverReturnsCleanAndPreservesDanger(): void
    {
        self::assertSame(Severity::Warning, SkillCheckReport::fallbackSeverityForInvalidReport(Severity::None));
        self::assertSame(Severity::Warning, SkillCheckReport::fallbackSeverityForInvalidReport(Severity::Info));
        self::assertSame(Severity::Warning, SkillCheckReport::fallbackSeverityForInvalidReport(null));
        self::assertSame(Severity::Warning, SkillCheckReport::fallbackSeverityForInvalidReport(Severity::Warning));
        self::assertSame(Severity::Danger, SkillCheckReport::fallbackSeverityForInvalidReport(Severity::Danger));
    }
}
