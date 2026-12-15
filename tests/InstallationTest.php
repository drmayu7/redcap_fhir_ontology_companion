<?php

declare(strict_types=1);

namespace DrMayu7\FhirOntologyCompanion\Tests;

use DrMayu7\FhirOntologyCompanion\Tests\support\FakeRedcap;
use DrMayu7\FhirOntologyCompanion\Tests\support\FakeTerminologyServer;
use PHPUnit\Framework\TestCase;

final class InstallationTest extends TestCase
{
    public function testDeclaresTheNamesAndVersionsREDCapChecksWhenEnablingIt(): void
    {
        $config = (new FakeRedcap())->config;

        self::assertSame('FHIR Ontology Companion', $config['name']);
        self::assertSame('DrMayu7\FhirOntologyCompanion', $config['namespace']);
        self::assertSame(16, $config['framework-version']);
        self::assertSame('8.0.0', $config['compatibility']['php-version-min']);
    }

    public function testHasNoEffectInAProjectWithoutItsTags(): void
    {
        $server = new FakeTerminologyServer();
        $redcap = new FakeRedcap();
        $redcap->createProject(7, [
            'dx' => ['form' => 'visit', 'annotation' => ''],
            'dx_note' => ['form' => 'visit', 'annotation' => '@READONLY'],
        ]);

        $redcap->enableModuleInProject(7);
        $redcap->saveForm(7, '1', 'visit', ['dx' => '123456|http://snomed.info/sct', 'dx_note' => 'typed']);
        $redcap->runCrons();

        self::assertSame(
            ['dx' => '123456|http://snomed.info/sct', 'dx_note' => 'typed'],
            $redcap->record(7, '1')
        );
        self::assertSame([], $server->requests());
    }
}
