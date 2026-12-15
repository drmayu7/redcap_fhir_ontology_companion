<?php

declare(strict_types=1);

/**
 * The part of REDCap's External Module framework that the module uses, backed by FakeRedcap.
 *
 * Written from the public framework docs, never from REDCap source. Add a method only when the module
 * starts to use it: calling anything missing here is a fatal error, so nothing goes unnoticed.
 */

namespace ExternalModules;

use DrMayu7\FhirOntologyCompanion\Tests\support\FakeRedcap;

abstract class AbstractExternalModule
{
    /** @return int|null null outside a project, such as in the Control Center or a cron */
    public function getProjectId()
    {
        return FakeRedcap::current()->projectContext();
    }

    /** @return User the signed-in user */
    public function getUser()
    {
        return new User();
    }
}

final class User
{
    /** @return bool for the current project */
    public function hasDesignRights()
    {
        return FakeRedcap::current()->userHasDesignRights();
    }
}
