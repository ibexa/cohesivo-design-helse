<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Command;

use Ibexa\DesignHelse\Command\CheckTemplatesCommand;
use Ibexa\DesignHelse\Coverage\TemplateReferenceCollector;
use Ibexa\DesignHelse\Twig\FallbackLoader;
use Ibexa\Tests\DesignHelse\Coverage\ArrayConfigResolver;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Twig\Loader\FilesystemLoader;

final class CheckTemplatesCommandTest extends TestCase
{
    private const THEMES = __DIR__ . '/../../../src/bundle/Resources/views/themes';

    private string $tmp;

    protected function setUp(): void
    {
        $this->tmp = sys_get_temp_dir() . '/helse-check-templates-' . bin2hex(random_bytes(4));
        mkdir($this->tmp, 0777, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->tmp);
    }

    private function designLoader(): FilesystemLoader
    {
        $loader = new FilesystemLoader();
        $loader->addPath(self::THEMES . '/helse', 'ibexadesign');

        return $loader;
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function tester(array $parameters, ?FilesystemLoader $designLoader = null, ?FallbackLoader $fallbackLoader = null, array $prospectThemes = []): CommandTester
    {
        $designLoader ??= $this->designLoader();
        $command = new CheckTemplatesCommand(
            new TemplateReferenceCollector(new ArrayConfigResolver($parameters)),
            $designLoader,
            $fallbackLoader ?? new FallbackLoader($designLoader),
            'en',
            $this->tmp,
            $prospectThemes,
            $this->tmp . '/templates',
        );

        // Ibexa's console adds `--siteaccess` to the application definition, not to each command.
        $application = new Application();
        $application->getDefinition()->addOption(new InputOption('siteaccess', null, InputOption::VALUE_OPTIONAL));
        $application->add($command);

        return new CommandTester($application->find('helse:check:templates'));
    }

    private static function article(): array
    {
        return ['content_view' => ['full' => ['article' => ['template' => '@ibexadesign/full/article.html.twig']]]];
    }

    public function testExitsWithFailureAndListsMissingTemplate(): void
    {
        $tester = $this->tester(self::article());

        self::assertSame(1, $tester->execute(['--siteaccess' => 'en']));
        $display = $tester->getDisplay();
        self::assertStringContainsString('content_view.full.article', $display);
        self::assertStringContainsString('@ibexadesign/full/article.html.twig', $display);
        self::assertMatchesRegularExpression('/full\/article\.html\.twig[\s|]+missing/', $display);
    }

    public function testOnlyAndExceptScopeTheRowsAndTheExitCode(): void
    {
        $parameters = ['content_view' => ['full' => [
            'article' => ['template' => '@ibexadesign/full/article.html.twig'],
            'product' => ['template' => '@ibexadesign/full/product.html.twig'],
        ]]];
        $options = ['--siteaccess' => 'en', '--only' => 'content_view.full', '--except' => '*product*'];

        $tester = $this->tester($parameters);
        self::assertSame(1, $tester->execute($options));
        self::assertStringContainsString('full/article.html.twig', $tester->getDisplay());
        self::assertStringNotContainsString('full/product.html.twig', $tester->getDisplay());

        $tester = $this->tester($parameters, $this->appLevelTheme('helse'));
        self::assertSame(0, $tester->execute($options));
        self::assertStringNotContainsString('full/product.html.twig', $tester->getDisplay());
    }

    public function testOnlyDropsRowsOutsideThePrefixesAndReportStaysFullWithoutFilters(): void
    {
        $parameters = self::article() + ['pagelayout' => '@ibexadesign/pagelayout.html.twig'];
        $report = $this->tmp . '/matrix.md';

        $tester = $this->tester($parameters);
        self::assertSame(0, $tester->execute(['--siteaccess' => 'en', '--only' => 'pagelayout,page_layout', '--report' => $report]));
        self::assertStringNotContainsString('full/article', (string)file_get_contents($report));

        $tester->execute(['--siteaccess' => 'en', '--report' => $report]);
        self::assertStringContainsString('full/article', (string)file_get_contents($report));
    }

    public function testExitsSuccessfullyWhenEveryTemplateIsAHelseTemplate(): void
    {
        $tester = $this->tester(['pagelayout' => '@ibexadesign/pagelayout.html.twig']);

        self::assertSame(0, $tester->execute(['--siteaccess' => 'en']));
        self::assertMatchesRegularExpression('/pagelayout\.html\.twig[\s|]+helse/', $tester->getDisplay());
    }

    public function testFallbackLoaderIsDisabledSoFallbacksDoNotHideMissingTemplates(): void
    {
        $designLoader = $this->designLoader();
        $fallbackLoader = new FallbackLoader($designLoader);
        self::assertTrue($fallbackLoader->exists('@ibexadesign/full/article.html.twig'));

        $tester = $this->tester(self::article(), $designLoader, $fallbackLoader);

        self::assertSame(1, $tester->execute(['--siteaccess' => 'en']));
        self::assertFalse($fallbackLoader->exists('@ibexadesign/full/article.html.twig'));
    }

    public function testStockTemplatesPassUnlessStrict(): void
    {
        // Another theme of the design list, laid out like a bundle's `views/themes/standard`.
        $standard = $this->tmp . '/Resources/views/themes/standard';
        mkdir($standard . '/full', 0777, true);
        touch($standard . '/full/article.html.twig');
        $designLoader = $this->designLoader();
        $designLoader->addPath($standard, 'ibexadesign');

        $tester = $this->tester(self::article(), $designLoader);
        self::assertSame(0, $tester->execute(['--siteaccess' => 'en']));
        self::assertMatchesRegularExpression('/full\/article\.html\.twig[\s|]+stock/', $tester->getDisplay());

        $tester = $this->tester(self::article(), $designLoader);
        self::assertSame(1, $tester->execute(['--siteaccess' => 'en', '--strict' => true]));
    }

    public function testBundleTemplateOutsideAnyThemeFailsLikeMissing(): void
    {
        mkdir($this->tmp . '/SomeBundle/blocks', 0777, true);
        touch($this->tmp . '/SomeBundle/blocks/x.html.twig');
        $designLoader = $this->designLoader();
        $designLoader->addPath($this->tmp . '/SomeBundle', 'SomeBundle');

        $tester = $this->tester(['content_view' => ['full' => ['x' => ['template' => '@SomeBundle/blocks/x.html.twig']]]], $designLoader);

        self::assertSame(1, $tester->execute(['--siteaccess' => 'en']));
        self::assertMatchesRegularExpression('/blocks\/x\.html\.twig[\s|]+bundle/', $tester->getDisplay());
        self::assertStringContainsString('bundle: 1', $tester->getDisplay());
    }

    public function testDesignTemplateResolvedOutsideAThemeDirectoryIsBundle(): void
    {
        mkdir($this->tmp . '/templates/full', 0777, true);
        touch($this->tmp . '/templates/full/article.html.twig');
        $designLoader = $this->designLoader();
        $designLoader->addPath($this->tmp . '/templates', 'ibexadesign');

        $tester = $this->tester(self::article(), $designLoader);

        self::assertSame(1, $tester->execute(['--siteaccess' => 'en']));
        self::assertMatchesRegularExpression('/full\/article\.html\.twig[\s|]+bundle/', $tester->getDisplay());
    }

    private function appLevelTheme(string $theme): FilesystemLoader
    {
        // Ibexa's design engine registers `%twig.default_path%/themes/<theme>/` ahead of the bundle themes.
        $dir = $this->tmp . '/templates/themes/' . $theme;
        mkdir($dir . '/full', 0777, true);
        touch($dir . '/full/article.html.twig');
        $designLoader = new FilesystemLoader();
        $designLoader->addPath($dir, 'ibexadesign');
        $designLoader->addPath(self::THEMES . '/helse', 'ibexadesign');

        return $designLoader;
    }

    public function testAppLevelProspectThemeTemplateIsHelse(): void
    {
        $tester = $this->tester(self::article(), $this->appLevelTheme('acme'), null, ['acme']);

        self::assertSame(0, $tester->execute(['--siteaccess' => 'en']));
        self::assertMatchesRegularExpression('/full\/article\.html\.twig[\s|]+helse/', $tester->getDisplay());
    }

    public function testAppLevelHelseThemeOverrideIsHelse(): void
    {
        foreach (['helse', 'helse_commerce'] as $theme) {
            $tester = $this->tester(self::article(), $this->appLevelTheme($theme));

            self::assertSame(0, $tester->execute(['--siteaccess' => 'en']), $theme);
            self::assertMatchesRegularExpression('/full\/article\.html\.twig[\s|]+helse/', $tester->getDisplay(), $theme);
        }
    }

    public function testAppLevelTemplateOfAnotherThemeIsStock(): void
    {
        // Not a prospect theme and not a Helse override: an app-level theme like any other in the design list.
        $tester = $this->tester(self::article(), $this->appLevelTheme('standard'));

        self::assertSame(0, $tester->execute(['--siteaccess' => 'en']));
        self::assertMatchesRegularExpression('/full\/article\.html\.twig[\s|]+stock/', $tester->getDisplay());
    }

    public function testBundleLevelProspectThemeTemplateIsHelse(): void
    {
        $dir = $this->tmp . '/AcmeBundle/Resources/views/themes/acme';
        mkdir($dir . '/full', 0777, true);
        touch($dir . '/full/article.html.twig');
        $designLoader = $this->designLoader();
        $designLoader->prependPath($dir, 'ibexadesign');

        $tester = $this->tester(self::article(), $designLoader, null, ['acme']);

        self::assertSame(0, $tester->execute(['--siteaccess' => 'en']));
        self::assertMatchesRegularExpression('/full\/article\.html\.twig[\s|]+helse/', $tester->getDisplay());
    }

    public function testWarnsWhenNoViewTemplatesWereFound(): void
    {
        $tester = $this->tester(['pagelayout' => '@ibexadesign/pagelayout.html.twig']);
        $tester->execute(['--siteaccess' => 'en']);
        self::assertStringContainsString('No content_view or location_view templates found', $tester->getDisplay());

        $tester = $this->tester(self::article());
        $tester->execute(['--siteaccess' => 'en']);
        self::assertStringNotContainsString('No content_view or location_view templates found', $tester->getDisplay());
    }

    public function testUsesTheGivenSiteAccess(): void
    {
        $tester = $this->tester(self::article());

        // ArrayConfigResolver only answers for scope "en": another siteaccess has no references at all.
        self::assertSame(0, $tester->execute(['--siteaccess' => 'de']));
        self::assertStringNotContainsString('content_view.full.article', $tester->getDisplay());
    }

    public function testReportIsWrittenGroupedBySourceWithTheCreamyInventory(): void
    {
        $creamy = $this->tmp . '/vendor/ibexa/prototype-design-creamy/src/bundle/Resources/views/themes/creamy';
        mkdir($creamy . '/full', 0777, true);
        touch($creamy . '/full/article.html.twig');
        touch($creamy . '/pagelayout.html.twig');
        $report = $this->tmp . '/docs/coverage-matrix.md';

        $tester = $this->tester(self::article() + ['pagelayout' => '@ibexadesign/pagelayout.html.twig']);
        $tester->execute(['--siteaccess' => 'en', '--report' => $report]);

        self::assertFileExists($report);
        $markdown = (string)file_get_contents($report);
        self::assertStringContainsString('| source | template | status |', $markdown);
        self::assertStringContainsString('| bundle | 0 |', $markdown);
        self::assertStringContainsString('resolved in another theme of the design list', $markdown);
        self::assertStringContainsString('## content_view', $markdown);
        self::assertStringContainsString('## pagelayout', $markdown);
        self::assertStringContainsString('| content_view.full.article | `@ibexadesign/full/article.html.twig` | missing |', $markdown);
        self::assertStringContainsString('| pagelayout | `@ibexadesign/pagelayout.html.twig` | helse |', $markdown);
        self::assertStringContainsString('| `full/article.html.twig` | absent |', $markdown);
        self::assertStringContainsString('| `pagelayout.html.twig` | present |', $markdown);
    }
}
