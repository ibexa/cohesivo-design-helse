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
    private function tester(array $parameters, ?FilesystemLoader $designLoader = null, ?FallbackLoader $fallbackLoader = null, array $prospectThemes = [], array $bundles = [], ?callable $runner = null): CommandTester
    {
        $designLoader ??= $this->designLoader();
        $command = new CheckTemplatesCommand(
            new TemplateReferenceCollector(new ArrayConfigResolver($parameters), bundles: $bundles),
            $designLoader,
            $fallbackLoader ?? new FallbackLoader($designLoader),
            'en',
            $this->tmp,
            $prospectThemes,
            $this->tmp . '/templates',
            $runner,
        );

        // Cohesivo's console adds `--siteaccess` to the application definition, not to each command.
        $application = new Application();
        $application->getDefinition()->addOption(new InputOption('siteaccess', null, InputOption::VALUE_OPTIONAL));
        $application->addCommand($command);

        return new CommandTester($application->find('helse:check:templates'));
    }

    private static function event(): array
    {
        return ['content_view' => ['full' => ['event' => ['template' => '@ibexadesign/full/event.html.twig']]]];
    }

    public function testExitsWithFailureAndListsMissingTemplate(): void
    {
        $tester = $this->tester(self::event());

        self::assertSame(1, $tester->execute(['--siteaccess' => 'en']));
        $display = $tester->getDisplay();
        self::assertStringContainsString('content_view.full.event', $display);
        self::assertStringContainsString('@ibexadesign/full/event.html.twig', $display);
        self::assertMatchesRegularExpression('/full\/event\.html\.twig[\s|]+missing/', $display);
    }

    /**
     * @param array<string, array{int, string}> $results exit code and stdout by siteaccess
     * @param list<list<string>> $calls
     */
    private function runner(array $results, array &$calls = []): callable
    {
        return static function (array $arguments) use ($results, &$calls): array {
            $calls[] = $arguments;
            preg_match('/^--siteaccess=(.+)$/m', implode("\n", $arguments), $match);

            return $results[$match[1]];
        };
    }

    private static function jsonLine(string $source, string $status): string
    {
        $counts = array_fill_keys(['helse', 'stock', 'bundle', 'library', 'alias', 'missing'], 0);
        $counts[$status] = 1;
        $row = ['source' => $source, 'template' => '@ibexadesign/x.html.twig', 'status' => $status, 'resolved' => ''];

        return "noise from the log\nHELSE_CHECK_JSON " . json_encode(['rows' => [$row], 'counts' => $counts, 'views' => true]);
    }

    public function testSiteaccessesRunsOneProcessPerSiteaccessAndMergesTheSections(): void
    {
        $calls = [];
        $tester = $this->tester([], runner: $this->runner([
            'en' => [0, self::jsonLine('pagelayout', 'helse')],
            'corporate' => [1, self::jsonLine('portal.x', 'missing')],
        ], $calls));
        $report = $this->tmp . '/matrix.md';

        self::assertSame(1, $tester->execute(['--siteaccesses' => 'en,corporate', '--strict' => true, '--only' => 'a', '--except' => 'b', '--report' => $report]));

        self::assertSame(['helse:check:templates', '--siteaccess=en', '--format=json', '--only=a', '--except=b', '--strict'], $calls[0]);
        self::assertSame('--siteaccess=corporate', $calls[1][1]);
        $display = $tester->getDisplay();
        self::assertSame(2, substr_count($display, 'Template coverage for siteaccess'));
        self::assertMatchesRegularExpression('/portal\.x[\s|]+@ibexadesign\/x\.html\.twig[\s|]+missing/', $display);
        $matrix = (string)file_get_contents($report);
        self::assertStringContainsString('Siteaccess `en`', $matrix);
        self::assertStringContainsString('Siteaccess `corporate`', $matrix);
        self::assertStringContainsString('--siteaccesses=en,corporate', $matrix);
    }

    public function testSiteaccessesExitsSuccessfullyWhenEveryRunDoes(): void
    {
        $tester = $this->tester([], runner: $this->runner(['en' => [0, self::jsonLine('a', 'helse')], 'site' => [0, self::jsonLine('b', 'stock')]]));

        self::assertSame(0, $tester->execute(['--siteaccesses' => 'en,site']));
    }

    public function testSiteaccessesFailsWhenARunProducesNoResult(): void
    {
        $tester = $this->tester([], runner: $this->runner(['en' => [0, self::jsonLine('a', 'helse')], 'site' => [255, 'PHP Fatal error']]));

        self::assertSame(1, $tester->execute(['--siteaccesses' => 'en,site']));
        self::assertStringContainsString('produced no result', $tester->getDisplay());
    }

    public function testSiteaccessesRunsADuplicatedNameOnce(): void
    {
        $calls = [];
        $tester = $this->tester([], runner: $this->runner(['en' => [0, self::jsonLine('a', 'helse')]], $calls));

        self::assertSame(0, $tester->execute(['--siteaccesses' => 'en,en']));
        self::assertCount(1, $calls);
        self::assertSame(1, substr_count($tester->getDisplay(), 'Template coverage for siteaccess'));
    }

    public function testAFailedSiteaccessIsListedAsFailed(): void
    {
        $tester = $this->tester([], runner: $this->runner(['en' => [0, self::jsonLine('a', 'helse')], 'site' => [255, 'PHP Fatal error']]));

        self::assertSame(1, $tester->execute(['--siteaccesses' => 'en,site']));
        self::assertStringContainsString('site: failed', $tester->getDisplay());
        self::assertStringNotContainsString('en: failed', $tester->getDisplay());
    }

    public function testTheReportFileListsAFailedSiteaccess(): void
    {
        $tester = $this->tester([], runner: $this->runner(['en' => [0, self::jsonLine('a', 'helse')], 'site' => [255, 'PHP Fatal error']]));
        $report = $this->tmp . '/failed.md';

        self::assertSame(1, $tester->execute(['--siteaccesses' => 'en,site', '--report' => $report]));
        $matrix = (string)file_get_contents($report);
        self::assertStringContainsString('Siteaccess `site`', $matrix);
        self::assertStringContainsString('site: failed', $matrix);
        self::assertStringNotContainsString('en: failed', $matrix);
    }

    public function testTheReportIsWrittenWhenEverySiteaccessFailed(): void
    {
        $tester = $this->tester([], runner: $this->runner(['site' => [255, 'PHP Fatal error']]));
        $report = $this->tmp . '/all-failed.md';

        self::assertSame(1, $tester->execute(['--siteaccesses' => 'site', '--report' => $report]));
        self::assertStringContainsString('site: failed', (string)file_get_contents($report));
    }

    public function testTheJsonMarkerIsPrintedRaw(): void
    {
        $tester = $this->tester(['content_view' => ['full' => ['event' => ['template' => '@ibexadesign/<info>x</info>.html.twig']]]]);

        $tester->execute(['--siteaccess' => 'en', '--format' => 'json']);

        self::assertStringContainsString('<info>x<\/info>', $tester->getDisplay());
    }

    public function testFormatJsonPrintsOneMarkedLineWithTheSectionOfTheSingleSiteaccess(): void
    {
        $tester = $this->tester(self::event());

        self::assertSame(1, $tester->execute(['--siteaccess' => 'en', '--format' => 'json']));
        $lines = array_values(array_filter(explode("\n", $tester->getDisplay()), static fn (string $l): bool => str_starts_with($l, 'HELSE_CHECK_JSON ')));
        self::assertCount(1, $lines);
        $section = json_decode(substr($lines[0], strlen('HELSE_CHECK_JSON ')), true);
        self::assertSame('content_view.full.event', $section['rows'][0]['source']);
        self::assertSame(1, $section['counts']['missing']);
    }

    public function testInvitationTemplatesAreLibraryAndDoNotFail(): void
    {
        mkdir($this->tmp . '/bundle/invitation', 0777, true);
        file_put_contents($this->tmp . '/bundle/invitation/form.html.twig', 'form');
        $designLoader = $this->designLoader();
        $designLoader->addPath($this->tmp . '/bundle', 'IbexaUser');
        $tester = $this->tester(['user_invitation.templates.form' => '@IbexaUser/invitation/form.html.twig'], $designLoader);

        self::assertSame(0, $tester->execute(['--siteaccess' => 'en']));
        self::assertMatchesRegularExpression('/user_invitation\.templates\.form[\s|]+@IbexaUser\/invitation\/form\.html\.twig[\s|]+library/', $tester->getDisplay());
    }

    public function testOnlyAndExceptScopeTheRowsAndTheExitCode(): void
    {
        $parameters = ['content_view' => ['full' => [
            'event' => ['template' => '@ibexadesign/full/event.html.twig'],
            'product' => ['template' => '@ibexadesign/full/product.html.twig'],
        ]]];
        $options = ['--siteaccess' => 'en', '--only' => 'content_view.full', '--except' => '*product*'];

        $tester = $this->tester($parameters);
        self::assertSame(1, $tester->execute($options));
        self::assertStringContainsString('full/event.html.twig', $tester->getDisplay());
        self::assertStringNotContainsString('full/product.html.twig', $tester->getDisplay());

        $tester = $this->tester($parameters, $this->appLevelTheme('helse'));
        self::assertSame(0, $tester->execute($options));
        self::assertStringNotContainsString('full/product.html.twig', $tester->getDisplay());
    }

    public function testOnlyDropsRowsOutsideThePrefixesAndReportStaysFullWithoutFilters(): void
    {
        $parameters = self::event() + ['pagelayout' => '@ibexadesign/pagelayout.html.twig'];
        $report = $this->tmp . '/matrix.md';

        $tester = $this->tester($parameters);
        self::assertSame(0, $tester->execute(['--siteaccess' => 'en', '--only' => 'pagelayout,page_layout', '--report' => $report]));
        self::assertStringNotContainsString('full/event', (string)file_get_contents($report));

        $tester->execute(['--siteaccess' => 'en', '--report' => $report]);
        self::assertStringContainsString('full/event', (string)file_get_contents($report));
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
        self::assertTrue($fallbackLoader->exists('@ibexadesign/full/event.html.twig'));

        $tester = $this->tester(self::event(), $designLoader, $fallbackLoader);

        self::assertSame(1, $tester->execute(['--siteaccess' => 'en']));
        self::assertFalse($fallbackLoader->exists('@ibexadesign/full/event.html.twig'));
    }

    public function testAliasedBlockOnlyViewTypeIsAliasAndDoesNotFail(): void
    {
        $tester = $this->tester(['content_view' => [
            'card_tall' => ['article' => ['template' => '@ibexadesign/card_tall/article.html.twig']],
            'teaser' => ['image' => ['template' => '@ibexadesign/teaser/image/wide.html.twig']],
        ]]);

        self::assertSame(0, $tester->execute(['--siteaccess' => 'en', '--strict' => true]));
        $display = $tester->getDisplay();
        self::assertMatchesRegularExpression('/card_tall\/article\.html\.twig[\s|]+alias[\s|]+@ibexadesign\/card\/article\.html\.twig/', $display);
        self::assertMatchesRegularExpression('/teaser\/image\/wide\.html\.twig[\s|]+alias[\s|]+@ibexadesign\/embed\/image\.html\.twig/', $display);
        self::assertStringContainsString('alias: 2, missing: 0', $display);
    }

    public function testViewTypeWithoutAnAliasTargetStaysMissing(): void
    {
        $tester = $this->tester(self::event());

        self::assertSame(1, $tester->execute(['--siteaccess' => 'en']));
        self::assertStringContainsString('alias: 0, missing: 1', $tester->getDisplay());
    }

    public function testFormBuilderContentNameIsLibraryWhateverResolvesIt(): void
    {
        // The template lives in the admin design, so the site design finds nothing: missing would fail the gate.
        $tester = $this->tester(['content_view' => ['ezplatform_form_builder_content_name' => ['content_name' => ['template' => '@ibexadesign/content/content_name.html.twig']]]]);

        self::assertSame(0, $tester->execute(['--siteaccess' => 'en']));
        self::assertMatchesRegularExpression('/content_name\.html\.twig[\s|]+library/', $tester->getDisplay());
    }

    public function testFormBuilderContentNameIsLibraryWhenTheAdminThemeAnswersIt(): void
    {
        // The portal design lists the `admin` theme, which has the template: `stock`, which --strict would fail.
        mkdir($this->tmp . '/vendor/ibexa/admin-ui/views/themes/admin/content', 0777, true);
        file_put_contents($this->tmp . '/vendor/ibexa/admin-ui/views/themes/admin/content/content_name.html.twig', '');
        $loader = $this->designLoader();
        $loader->addPath($this->tmp . '/vendor/ibexa/admin-ui/views/themes/admin', 'ibexadesign');
        $tester = $this->tester(['content_view' => ['ezplatform_form_builder_content_name' => ['content_name' => ['template' => '@ibexadesign/content/content_name.html.twig']]]], $loader);

        self::assertSame(0, $tester->execute(['--siteaccess' => 'en', '--strict' => true]));
        self::assertMatchesRegularExpression('/content_name\.html\.twig[\s|]+library/', $tester->getDisplay());
        self::assertStringContainsString('stock: 0', $tester->getDisplay());
    }

    public function testAStockFieldTypeLibraryIsLibraryButHelsesOwnFieldTemplateStaysHelse(): void
    {
        // The address bundle's field template answered by its stock theme: `library`, so --strict passes on it.
        mkdir($this->tmp . '/vendor/ibexa/fieldtype-address/views/themes/standard/address/field_type', 0777, true);
        file_put_contents($this->tmp . '/vendor/ibexa/fieldtype-address/views/themes/standard/address/field_type/content_fields.html.twig', '');
        mkdir($this->tmp . '/vendor/ibexa/x/views/themes/standard/other', 0777, true);
        file_put_contents($this->tmp . '/vendor/ibexa/x/views/themes/standard/other/content_fields.html.twig', '');
        $loader = $this->designLoader();
        $loader->addPath($this->tmp . '/vendor/ibexa/fieldtype-address/views/themes/standard', 'ibexadesign');
        $loader->addPath($this->tmp . '/vendor/ibexa/x/views/themes/standard', 'ibexadesign');
        $tester = $this->tester(['field_templates' => [
            ['template' => '@ibexadesign/address/field_type/content_fields.html.twig', 'priority' => 0],
            ['template' => '@ibexadesign/fields/content_fields.html.twig', 'priority' => 100],
        ]], $loader);

        self::assertSame(0, $tester->execute(['--siteaccess' => 'en', '--strict' => true]));
        $display = $tester->getDisplay();
        self::assertMatchesRegularExpression('/address\/field_type\/content_fields\.html\.twig[\s|]+library/', $display);
        self::assertMatchesRegularExpression('/fields\/content_fields\.html\.twig[\s|]+helse/', $display);

        // A field template that is not a listed library stays `stock` and fails --strict.
        $tester = $this->tester(['field_templates' => [['template' => '@ibexadesign/other/content_fields.html.twig', 'priority' => 0]]], $loader);
        self::assertSame(1, $tester->execute(['--siteaccess' => 'en', '--strict' => true]));
        self::assertMatchesRegularExpression('/other\/content_fields\.html\.twig[\s|]+stock/', $tester->getDisplay());
    }

    public function testTheKnownUpstreamTeaserTypoIsLibraryAndDoesNotFail(): void
    {
        // prototype_creamy_views.yaml points `teaser.default` at the non-design `@ibexa/` namespace (Ruling R4).
        $tester = $this->tester(['content_view' => ['teaser' => ['default' => ['template' => '@ibexa/teaser/default.html.twig']]]]);

        self::assertSame(0, $tester->execute(['--siteaccess' => 'en']));
        self::assertMatchesRegularExpression('/@ibexa\/teaser\/default\.html\.twig[\s|]+library/', $tester->getDisplay());
    }

    public function testTheUpstreamDefectListMatchesSourceAndTemplateTogether(): void
    {
        // Another source with the same broken path, or the same source with another missing template, is a real gap.
        $tester = $this->tester(['content_view' => [
            'teaser' => ['default' => ['template' => '@ibexadesign/teaser/elsewhere.html.twig']],
            'line' => ['teaser' => ['template' => '@ibexa/teaser/default.html.twig']],
        ]], fallbackLoader: new FallbackLoader(new FilesystemLoader()));

        self::assertSame(1, $tester->execute(['--siteaccess' => 'en']));
        self::assertStringContainsString('library: 0, alias: 0, missing: 2', $tester->getDisplay());
    }

    public function testAliasRowsShowTheirTargetInTheReport(): void
    {
        $report = $this->tmp . '/matrix.md';
        $tester = $this->tester(['content_view' => ['card_tall' => ['article' => ['template' => '@ibexadesign/card_tall/article.html.twig']]]]);

        $tester->execute(['--siteaccess' => 'en', '--report' => $report]);

        self::assertStringContainsString('| content_view.card_tall.article | `@ibexadesign/card_tall/article.html.twig` | alias (`@ibexadesign/card/article.html.twig`) |', (string)file_get_contents($report));
        self::assertStringContainsString('| alias | 1 |', (string)file_get_contents($report));
    }

    public function testStockTemplatesPassUnlessStrict(): void
    {
        // Another theme of the design list, laid out like a bundle's `views/themes/standard`.
        $standard = $this->tmp . '/Resources/views/themes/standard';
        mkdir($standard . '/full', 0777, true);
        touch($standard . '/full/event.html.twig');
        $designLoader = $this->designLoader();
        $designLoader->addPath($standard, 'ibexadesign');

        $tester = $this->tester(self::event(), $designLoader);
        self::assertSame(0, $tester->execute(['--siteaccess' => 'en']));
        self::assertMatchesRegularExpression('/full\/event\.html\.twig[\s|]+stock/', $tester->getDisplay());

        $tester = $this->tester(self::event(), $designLoader);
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

    public function testBundleFieldTemplatesAndKeptDefaultsAreLibraryAndDoNotFail(): void
    {
        mkdir($this->tmp . '/SomeBundle/fields', 0777, true);
        touch($this->tmp . '/SomeBundle/fields/taxonomy.html.twig');
        touch($this->tmp . '/SomeBundle/fields/text_linked.html.twig');
        $designLoader = $this->designLoader();
        $designLoader->addPath($this->tmp . '/SomeBundle', 'SomeBundle');
        $parameters = [
            'field_templates' => [
                ['template' => '@ibexadesign/fields/content_fields.html.twig', 'priority' => 100],
                ['template' => '@SomeBundle/fields/taxonomy.html.twig', 'priority' => 50],
            ],
            'content_view_defaults' => ['text_linked' => ['default' => ['template' => '@SomeBundle/fields/text_linked.html.twig', 'match' => []]]],
        ];

        $tester = $this->tester($parameters, $designLoader);
        self::assertSame(0, $tester->execute(['--siteaccess' => 'en']));
        self::assertMatchesRegularExpression('/fields\/taxonomy\.html\.twig[\s|]+library/', $tester->getDisplay());
        self::assertMatchesRegularExpression('/fields\/text_linked\.html\.twig[\s|]+library/', $tester->getDisplay());
        self::assertStringContainsString('bundle: 0, library: 2', $tester->getDisplay());

        // Any other default is a view Helse must style: a bundle template there still fails.
        $parameters['content_view_defaults'] = ['full' => ['default' => ['template' => '@SomeBundle/fields/text_linked.html.twig', 'match' => []]]];
        self::assertSame(1, $this->tester($parameters, $designLoader)->execute(['--siteaccess' => 'en']));
    }

    public function testOnlyMatchesWholeSourceSegments(): void
    {
        $parameters = ['content_view' => [
            'card' => ['article' => ['template' => '@ibexadesign/card/article.html.twig']],
            'card_wide' => ['article' => ['template' => '@ibexadesign/card_wide/article.html.twig']],
        ]];

        $tester = $this->tester($parameters);
        self::assertSame(0, $tester->execute(['--siteaccess' => 'en', '--only' => 'content_view.card']));
        self::assertStringNotContainsString('card_wide', $tester->getDisplay());

        self::assertSame(1, $this->tester($parameters)->execute(['--siteaccess' => 'en', '--only' => 'content_view']));
    }

    public function testDesignTemplateResolvedOutsideAThemeDirectoryIsBundle(): void
    {
        mkdir($this->tmp . '/templates/full', 0777, true);
        touch($this->tmp . '/templates/full/event.html.twig');
        $designLoader = $this->designLoader();
        $designLoader->addPath($this->tmp . '/templates', 'ibexadesign');

        $tester = $this->tester(self::event(), $designLoader);

        self::assertSame(1, $tester->execute(['--siteaccess' => 'en']));
        self::assertMatchesRegularExpression('/full\/event\.html\.twig[\s|]+bundle/', $tester->getDisplay());
    }

    private function appLevelTheme(string $theme): FilesystemLoader
    {
        // Cohesivo's design engine registers `%twig.default_path%/themes/<theme>/` ahead of the bundle themes.
        $dir = $this->tmp . '/templates/themes/' . $theme;
        mkdir($dir . '/full', 0777, true);
        touch($dir . '/full/event.html.twig');
        $designLoader = new FilesystemLoader();
        $designLoader->addPath($dir, 'ibexadesign');
        $designLoader->addPath(self::THEMES . '/helse', 'ibexadesign');

        return $designLoader;
    }

    public function testAppLevelProspectThemeTemplateIsHelse(): void
    {
        $tester = $this->tester(self::event(), $this->appLevelTheme('acme'), null, ['acme']);

        self::assertSame(0, $tester->execute(['--siteaccess' => 'en']));
        self::assertMatchesRegularExpression('/full\/event\.html\.twig[\s|]+helse/', $tester->getDisplay());
    }

    public function testAppLevelHelseThemeOverrideIsHelse(): void
    {
        foreach (['helse', 'helse_commerce'] as $theme) {
            $tester = $this->tester(self::event(), $this->appLevelTheme($theme));

            self::assertSame(0, $tester->execute(['--siteaccess' => 'en']), $theme);
            self::assertMatchesRegularExpression('/full\/event\.html\.twig[\s|]+helse/', $tester->getDisplay(), $theme);
        }
    }

    public function testAppLevelTemplateOfAnotherThemeIsStock(): void
    {
        // Not a prospect theme and not a Helse override: an app-level theme like any other in the design list.
        $tester = $this->tester(self::event(), $this->appLevelTheme('standard'));

        self::assertSame(0, $tester->execute(['--siteaccess' => 'en']));
        self::assertMatchesRegularExpression('/full\/event\.html\.twig[\s|]+stock/', $tester->getDisplay());
    }

    public function testBundleLevelProspectThemeTemplateIsHelse(): void
    {
        $dir = $this->tmp . '/AcmeBundle/Resources/views/themes/acme';
        mkdir($dir . '/full', 0777, true);
        touch($dir . '/full/event.html.twig');
        $designLoader = $this->designLoader();
        $designLoader->prependPath($dir, 'ibexadesign');

        $tester = $this->tester(self::event(), $designLoader, null, ['acme']);

        self::assertSame(0, $tester->execute(['--siteaccess' => 'en']));
        self::assertMatchesRegularExpression('/full\/event\.html\.twig[\s|]+helse/', $tester->getDisplay());
    }

    public function testWarnsWhenNoViewTemplatesWereFound(): void
    {
        $tester = $this->tester(['pagelayout' => '@ibexadesign/pagelayout.html.twig']);
        $tester->execute(['--siteaccess' => 'en']);
        self::assertStringContainsString('No content_view or location_view templates found', $tester->getDisplay());

        $tester = $this->tester(self::event());
        $tester->execute(['--siteaccess' => 'en']);
        self::assertStringNotContainsString('No content_view or location_view templates found', $tester->getDisplay());
    }

    public function testUsesTheGivenSiteAccess(): void
    {
        $tester = $this->tester(self::event());

        // ArrayConfigResolver only answers for scope "en": another siteaccess has no references at all.
        self::assertSame(0, $tester->execute(['--siteaccess' => 'de']));
        self::assertStringNotContainsString('content_view.full.event', $tester->getDisplay());
    }

    public function testReportIsWrittenGroupedBySourceWithTheCreamyInventory(): void
    {
        $creamy = $this->tmp . '/vendor/ibexa/prototype-design-creamy/src/bundle/Resources/views/themes/creamy';
        mkdir($creamy . '/full', 0777, true);
        touch($creamy . '/full/event.html.twig');
        touch($creamy . '/pagelayout.html.twig');
        $report = $this->tmp . '/docs/coverage-matrix.md';

        $tester = $this->tester(self::event() + ['pagelayout' => '@ibexadesign/pagelayout.html.twig']);
        $tester->execute(['--siteaccess' => 'en', '--report' => $report]);

        self::assertFileExists($report);
        $markdown = (string)file_get_contents($report);
        self::assertStringContainsString('| source | template | status |', $markdown);
        self::assertStringContainsString('| bundle | 0 |', $markdown);
        self::assertStringContainsString('resolved in another theme of the design list', $markdown);
        self::assertStringContainsString('## content_view', $markdown);
        self::assertStringContainsString('## pagelayout', $markdown);
        self::assertStringContainsString('| content_view.full.event | `@ibexadesign/full/event.html.twig` | missing |', $markdown);
        self::assertStringContainsString('| pagelayout | `@ibexadesign/pagelayout.html.twig` | helse |', $markdown);
        self::assertStringContainsString('| `full/event.html.twig` | absent |', $markdown);
        self::assertStringContainsString('| `pagelayout.html.twig` | present |', $markdown);
    }

    public function testHelpExplainsTheStorefrontRows(): void
    {
        $designLoader = $this->designLoader();
        $help = (new CheckTemplatesCommand(new TemplateReferenceCollector(new ArrayConfigResolver([])), $designLoader, null, 'en', $this->tmp))->getHelp();

        self::assertStringContainsString('storefront.<template>', $help);
        self::assertStringContainsString('--only=storefront', $help);
    }

    public function testStorefrontRowsAreStockUntilHelseShipsThemAndFailOnlyWhenStrict(): void
    {
        $storefront = $this->tmp . '/vendor/ibexa/storefront/src/bundle/Resources/views/themes/storefront';
        mkdir($storefront . '/cart', 0777, true);
        touch($storefront . '/cart/view.html.twig');
        $designLoader = $this->designLoader();
        $designLoader->addPath($storefront, 'ibexadesign');
        $report = $this->tmp . '/report.md';

        $tester = $this->tester(self::event(), $designLoader, bundles: ['IbexaStorefrontBundle' => 'Ibexa\\Bundle\\Storefront\\IbexaStorefrontBundle']);
        $tester->execute(['--siteaccess' => 'en', '--only' => 'storefront.cart/view', '--report' => $report]);

        self::assertMatchesRegularExpression('/storefront\.cart\/view\.html\.twig[\s|]+@ibexadesign\/cart\/view\.html\.twig[\s|]+stock/', $tester->getDisplay());
        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString("## storefront\n", (string)file_get_contents($report));

        $tester = $this->tester(self::event(), $designLoader, bundles: ['IbexaStorefrontBundle' => 'Ibexa\\Bundle\\Storefront\\IbexaStorefrontBundle']);
        self::assertSame(1, $tester->execute(['--siteaccess' => 'en', '--only' => 'storefront.cart/view', '--strict' => true]));
    }
}
