<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaForm\Security;

use Ibexa\Bundle\Core\DependencyInjection\Security\PolicyProvider\YamlPolicyProvider;

/**
 * Who may do what with the submissions of the forms, as Ibexa policies of the module "masilia_form": given by role in the admin.
 *
 * @internal
 */
final class FormPolicyProvider extends YamlPolicyProvider
{
    /** @return list<string> */
    protected function getFiles(): array
    {
        return [__DIR__.'/../Resources/config/policies.yaml'];
    }
}
