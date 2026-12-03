<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Templating;

use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\DesignEngine\Templating\TemplateNameResolverInterface;
use Ibexa\DesignEngine\Templating\TemplatePathRegistry;
use Ibexa\DesignEngine\Templating\ThemeTemplateNameResolver;
use Ibexa\DesignEngine\Templating\Twig\TwigThemeLoader;
use Masilia\IbexaFormBuilder\Templating\DesignScopedTemplateNameResolver;
use PHPUnit\Framework\TestCase;
use stdClass;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/**
 * What the siteaccess of a worker says (the design of the moment) changes between two messages; `@ibexadesign` has to follow it. Tested
 * with the real classes of the design engine: the resolver of Ibexa remembers (that is shown), the decorator does not mix the designs.
 */
final class DesignScopedTemplateNameResolverTest extends TestCase
{
    private string $root;
    private stdClass $siteaccess;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/masilia_design_resolver_'.bin2hex(random_bytes(4));
        $this->siteaccess = new stdClass();
        $this->siteaccess->design = 'mattcch';
        // the folder of the package (the design standard) and the folder of two designs that restyle the layout
        $this->file('standard/layout.twig', 'STANDARD[{% block c %}{% endblock %}]');
        $this->file('standard/child.twig', "{% extends '@ibexadesign/layout.twig' %}{% block c %}child{% endblock %}");
        $this->file('mattcch/layout.twig', 'MATTCCH[{% block c %}{% endblock %}]');
        $this->file('fossil/layout.twig', 'FOSSIL[{% block c %}{% endblock %}]');
    }

    protected function tearDown(): void
    {
        $this->remove($this->root);
    }

    private function file(string $path, string $source): void
    {
        $file = $this->root.'/'.$path;
        if (!is_dir(dirname($file))) {
            mkdir(dirname($file), 0o777, true);
        }
        file_put_contents($file, $source);
    }

    private function remove(string $path): void
    {
        foreach (glob($path.'/*') ?: [] as $entry) {
            is_dir($entry) ? $this->remove($entry) : unlink($entry);
        }
        @rmdir($path);
    }

    private function ibexa(): ThemeTemplateNameResolver
    {
        $siteaccess = $this->siteaccess;
        $config = $this->createMock(ConfigResolverInterface::class);
        $config->method('getParameter')->willReturnCallback(static fn (string $name): mixed => $name === 'design' ? $siteaccess->design : null);

        return new ThemeTemplateNameResolver($config);
    }

    /** A Twig as the design engine makes it: the design of the site first in its chain, then the package (`standard`). */
    private function twig(TemplateNameResolverInterface $resolver): Environment
    {
        $files = new FilesystemLoader();
        foreach (['mattcch', 'fossil'] as $design) {
            $files->addPath($this->root.'/'.$design, $design);
            $files->addPath($this->root.'/standard', $design);
        }
        $files->addPath($this->root.'/standard', 'standard');

        return new Environment(new TwigThemeLoader($resolver, new TemplatePathRegistry($this->root), $files), ['strict_variables' => true]);
    }

    private function renderFor(Environment $twig, string $design): string
    {
        $this->siteaccess->design = $design; // what the worker restores for the next message

        // the child of the package is the same file for every design: it extends `@ibexadesign/layout.twig`
        return $twig->render('@'.$design.'/child.twig');
    }

    public function testTheDesignEngineOfIbexaRemembersTheFirstDesignInAWorker(): void
    {
        $twig = $this->twig($this->ibexa());

        self::assertSame('MATTCCH[child]', $this->renderFor($twig, 'mattcch'));
        self::assertSame('MATTCCH[child]', $this->renderFor($twig, 'fossil'), 'the mail of the second site has the design of the first: what the decorator is for');
    }

    public function testTheMessagesOfSeveralSitesInTheSameProcessEachHaveTheirDesign(): void
    {
        $twig = $this->twig(new DesignScopedTemplateNameResolver($this->ibexa()));

        foreach ([['mattcch', 'MATTCCH[child]'], ['fossil', 'FOSSIL[child]'], ['mattcch', 'MATTCCH[child]'], ['fossil', 'FOSSIL[child]']] as [$design, $expected]) {
            self::assertSame($expected, $this->renderFor($twig, $design), $design);
        }
    }

    public function testADesignWithoutAFileOfItsOwnFallsBackToThePackage(): void
    {
        $twig = $this->twig(new DesignScopedTemplateNameResolver($this->ibexa()));
        unlink($this->root.'/fossil/layout.twig');

        self::assertSame('STANDARD[child]', $this->renderFor($twig, 'fossil'));
        self::assertSame('MATTCCH[child]', $this->renderFor($twig, 'mattcch'));
    }

    public function testANameOfADesignOrAPathWithoutTheNamespaceIsLeftAlone(): void
    {
        $resolver = new DesignScopedTemplateNameResolver($this->ibexa());

        self::assertSame('@fossil/layout.twig', $resolver->resolveTemplateName('@fossil/layout.twig'));
        self::assertSame('plain/page.twig', $resolver->resolveTemplateName('plain/page.twig'));
        self::assertSame('@mattcch/layout.twig', $resolver->resolveTemplateName('@ibexadesign/layout.twig'));
        self::assertTrue($resolver->isTemplateDesignNamespaced('@ibexadesign/layout.twig'));
        self::assertFalse($resolver->isTemplateDesignNamespaced('plain/page.twig'));
        self::assertSame('mattcch', $resolver->getCurrentDesign());
    }

    public function testASiteaccessWithoutADesignDoesNotBreak(): void
    {
        $this->siteaccess->design = null;
        $resolver = new DesignScopedTemplateNameResolver($this->ibexa());

        self::assertNull($resolver->getCurrentDesign());
        self::assertSame('plain/page.twig', $resolver->resolveTemplateName('plain/page.twig'));
    }
}
