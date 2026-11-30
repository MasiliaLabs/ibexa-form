<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaFormBuilder;

use Masilia\Bundle\IbexaFormBuilder\Security\FormBuilderPolicyProvider;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Bundle\Bundle;

/** Forms that editors build in the admin, as a field of a content, and the submissions of the visitors. */
final class MasiliaIbexaFormBuilderBundle extends Bundle
{
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        // The "masilia_form" permissions: who may see, export and delete the submissions.
        /** @var \Ibexa\Bundle\Core\DependencyInjection\IbexaCoreExtension $core */
        $core = $container->getExtension('ibexa');
        $core->addPolicyProvider(new FormBuilderPolicyProvider());
    }
}
