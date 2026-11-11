<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Command;

use Ibexa\DesignHelse\Coverage\TemplateReference;
use Ibexa\DesignHelse\Coverage\TemplateReferenceCollector;
use Ibexa\DesignHelse\Twig\FallbackLoader;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Process\Process;
use Twig\Loader\LoaderInterface;

/**
 * Guards against missing templates: resolves every template the siteaccess configuration references and says
 * whether Helse ships it (`helse`), another theme of the design list answers it (`stock`: storefront, standard),
 * a bundle answers it outside any theme (`bundle`) or nothing does (`missing`).
 *
 * `helse` also covers the project's deliberate Helse-design overrides: templates in a prospect theme
 * (`ibexa.design_helse.prospect_themes`, bundle- or app-level) and in app-level `templates/themes/helse*` directories.
 *
 * `bundle` fails like `missing`: a bundle template (`@IbexaFieldTypePage/blocks/banner.html.twig`) is not part of
 * any design, so it renders the bundle's own unstyled markup inside a Helse page and Helse has to take it over.
 * Except for `library` rows: a bundle template in a source listed in LIBRARY_SOURCES is not a page or a view
 * Helse must restyle, so it is reported but does not fail (see the constant).
 *
 * The styled fallbacks would otherwise make every missing template look fine at runtime, so the fallback loader
 * is switched off and names are resolved through the design-engine loader directly, which maps `@ibexadesign/`
 * onto the themes of the current siteaccess' design. Run it with Cohesivo's global `--siteaccess` option so the
 * design and the configuration are those of the site being checked.
 */
#[AsCommand(name: self::NAME, description: 'Checks which configured templates Helse provides, inherits or misses')]
final class CheckTemplatesCommand extends Command
{
    public const string NAME = 'helse:check:templates';

    public const string HELSE = 'helse';
    public const string STOCK = 'stock';
    public const string BUNDLE = 'bundle';
    public const string MISSING = 'missing';
    public const string LIBRARY = 'library';
    public const string ALIAS = 'alias';

    /** Prefix of the one stdout line `--format=json` prints, which `--siteaccesses` reads (other output is log noise). */
    private const string JSON_MARKER = 'HELSE_CHECK_JSON ';

    private const string THEMES_DIR = __DIR__ . '/../../bundle/Resources/views/themes';
    private const array HELSE_THEMES = ['helse', 'helse_commerce'];
    private const string DESIGN_NAMESPACE = '@ibexadesign/';
    private const array STATUSES = [self::HELSE, self::STOCK, self::BUNDLE, self::LIBRARY, self::ALIAS, self::MISSING];

    /**
     * Sources (fnmatch globs) whose `bundle` templates are reported as `library`, which does not fail the check:
     * - `field_templates.*`: other bundles' field template libraries (taxonomy, ezdam, query, page, richtext, core).
     *   Cohesivo takes each field block from the first template, by priority, that has it; Helse's
     *   `fields/content_fields.html.twig` (priority 100) wins every block it defines, and the rest are blocks for
     *   those bundles' own field types, not unstyled pages.
     * - the three `content_view_defaults` view types that keep core's value on purpose (config/dist/design_helse.yaml,
     *   DistConfigTest): `text_linked` (a bare link to an item), `asset_image` (an image asset rendered as its
     *   image) and `content_query_field` (ibexa/fieldtype-query's results list, rendered through its own views).
     */
    private const array LIBRARY_SOURCES = [
        'field_templates.*',
        'content_view_defaults.text_linked.*',
        'content_view_defaults.asset_image.*',
        'content_view_defaults.content_query_field.*',
        // A bundle path the design engine cannot override, reached only from the admin invitation flow (not themable).
        'user_invitation.templates.*',
    ];

    /**
     * Sources (fnmatch globs) rendered only in the back office, whose `@ibexadesign/` template lives in the admin
     * design, so the site design reports it `missing` (or `stock` where the design lists the admin theme, as `portal`
     * does): they are `library` however they resolve.
     * - `ezplatform_form_builder_content_name`: Form Builder's view type for a form's name in the submission list.
     */
    private const array BACK_OFFICE_SOURCES = [
        'content_view.ezplatform_form_builder_content_name.*',
    ];

    /**
     * Other bundles' field-type block libraries that a stock theme answers (`stock`), by template, for `field_templates.*`
     * sources only: they hold the blocks of those bundles' own field types (address, matrix, taxonomy, customer group,
     * measurement, SEO, DAM preview), not pages. Helse's `fields/content_fields.html.twig` sits at priority 100 and wins
     * every block it defines, so these are `library` like the bundle-path libraries in LIBRARY_SOURCES; Helse's own field
     * template rows stay `helse` and are still checked by `--strict`. Template value => the field types' bundle.
     */
    private const array STOCK_FIELD_LIBRARIES = [
        '@ibexadesign/address/field_type/content_fields.html.twig' => 'ibexa/fieldtype-address',
        '@ibexadesign/matrix_fieldtype/content_fields.html.twig' => 'ibexa/fieldtype-matrix',
        '@ibexadesign/ibexa/taxonomy/fieldtypes.html.twig' => 'ibexa/taxonomy',
        '@ibexadesign/product_catalog/field_type/customer_group.html.twig' => 'ibexa/product-catalog',
        '@ibexadesign/measurement/field_type/content_fields.html.twig' => 'ibexa/measurement',
        '@ibexadesign/ibexa/seo/field_type/content_fields.html.twig' => 'ibexa/seo',
        '@ibexadesign/ui/field_type/preview/ezdam.html.twig' => 'ibexa/connector-dam',
    ];

    /**
     * Rows that are known upstream configuration defects, not Helse gaps (source => template): reported `library`, so
     * they do not fail the check. Source and template must both match, so once upstream fixes the entry the row is
     * judged like any other.
     * - `content_view.teaser.default` (prototype-design-creamy, `prototype_creamy_views.yaml`) names
     *   `@ibexa/teaser/default.html.twig`: `@ibexa/` is not the design namespace and no bundle has that template, so
     *   it resolves in no design at all. Nothing a Helse page renders asks for the `teaser` view type (only Creamy's
     *   own `targeting/product` template does), so Helse does not ship a stand-in for a broken path.
     */
    private const array UPSTREAM_DEFECTS = [
        'content_view.teaser.default' => '@ibexa/teaser/default.html.twig',
    ];

    /**
     * Design-engine themes live in `views/themes/<theme>/` of their bundle (captured: the theme name); anything
     * else, except the app-level theme directory below, is not a theme.
     */
    private const string THEME_PATH_PATTERN = '#[/\\\\]views[/\\\\]themes[/\\\\]([^/\\\\]+)[/\\\\]#';

    /** App-level themes whose name starts with this are the project's own overrides of the Helse themes. */
    private const string HELSE_THEME_PREFIX = 'helse';

    /** View configurations; none at all usually means the siteaccess name is wrong. */
    private const array VIEW_SOURCES = ['content_view.', 'location_view.'];

    /** Theme inventories listed in the report: title => glob of theme roots under the project directory. */
    private const array INVENTORIES = [
        'Creamy' => 'vendor/ibexa/prototype-design-creamy*/src/bundle/Resources/views/themes/{creamy,creamy_commerce}',
        'Storefront' => 'vendor/ibexa/storefront/src/bundle/Resources/views/themes/storefront',
    ];

    /**
     * @param list<string> $prospectThemes `ibexa.design_helse.prospect_themes`
     * @param string|null $twigDefaultPath `twig.default_path`; the design engine reads app-level themes from its
     *                                     `themes/<theme>/` subdirectories (default `%kernel.project_dir%/templates`)
     */
    public function __construct(
        private readonly TemplateReferenceCollector $collector,
        private readonly LoaderInterface $designLoader,
        private readonly ?FallbackLoader $fallbackLoader,
        private readonly string $defaultSiteAccess,
        private readonly string $projectDir,
        private readonly array $prospectThemes = [],
        private readonly ?string $twigDefaultPath = null,
        /** @var (callable(list<string>): array{int, string})|null runs a console command line, returns exit code and stdout; null spawns a process */
        private readonly mixed $runner = null,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('report', null, InputOption::VALUE_REQUIRED, 'Write the coverage matrix as Markdown to this file')
            ->addOption('only', null, InputOption::VALUE_REQUIRED, 'Comma-separated source prefixes matched by whole dotted segments; keep only rows whose source is one of them or lies under one (content_view.card matches content_view.card.article, not content_view.card_dark; e.g. content_view.full,richtext)')
            ->addOption('except', null, InputOption::VALUE_REQUIRED, 'Comma-separated fnmatch globs; drop rows whose source matches one (e.g. "*product*")')
            ->addOption('siteaccesses', null, InputOption::VALUE_REQUIRED, 'Comma-separated siteaccesses: runs this command once per siteaccess in its own process and prints one section for each (e.g. en,site,corporate)')
            ->addOption('format', null, InputOption::VALUE_REQUIRED, 'Internal: "json" prints one machine-readable line for --siteaccesses to merge')
            ->addOption('strict', null, InputOption::VALUE_NONE, 'Also fail when a template comes from another theme')
            ->setHelp(<<<'HELP'
                Statuses: <info>helse</info> (a Helse theme, a prospect theme or an app-level templates/themes/helse* override ships it), <info>stock</info> (resolved in another theme of the design list),
                <info>bundle</info> (a bundle template outside any theme), <info>library</info> (a bundle template in a field_templates library, a default kept on purpose, a back-office view or a known upstream configuration defect; does not fail), <info>alias</info> (a block-only view type Helse draws with another view's template; the <info>resolved</info> column names it; does not fail), <info>missing</info>.
                Exit code 1 when anything is missing or bundle, or with <info>--strict</info> also when anything is stock.
                <info>--only</info> takes source prefixes matched by whole dotted segments; <info>--only</info> and <info>--except</info> scope the run (and the exit code and report) to some sources, so a task can gate just its own templates.
                Pass Cohesivo's global <info>--siteaccess</info> option to check one siteaccess, or <info>--siteaccesses=en,site,corporate</info> to run each in its own process (the design depends on the siteaccess the process starts in) and print one section per siteaccess; the exit code is the worst of them.
                With the storefront installed, rows <info>storefront.<template></info> list the templates that storefront controllers, Twig runtimes and form themes render by name (the cart, the checkout steps, order and shopping list pages, the status and discount badges, the storefront form themes); they are <info>stock</info> until Helse ships its own. <info>--only=storefront</info> checks just those. Rows <info>portal.<template></info> list the corporate portal pages, on a siteaccess whose design is <info>portal</info>.
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        // First thing: Twig's ChainLoader memoises exists(), so nothing may be resolved with fallbacks on.
        $this->fallbackLoader?->setEnabled(false);

        $io = new SymfonyStyle($input, $output);
        $names = array_values(array_unique(self::list($input->getOption('siteaccesses'))));
        $failed = false;
        $sections = [];
        $failures = [];

        if ($names !== []) {
            foreach ($names as $name) {
                [$exitCode, $section] = $this->runSiteAccess($name, $input);
                $failed = $failed || $exitCode !== Command::SUCCESS;
                if ($section === null) {
                    $io->error(sprintf('Checking siteaccess "%s" produced no result (exit code %d).', $name, $exitCode));
                    $io->writeln(sprintf('%s: failed', $name));
                    $failures[] = $name;
                    $failed = true;
                    continue;
                }
                $sections[$name] = $section;
                $this->printSection($io, $name, $section);
            }
        } else {
            $option = $input->hasOption('siteaccess') ? $input->getOption('siteaccess') : null;
            $siteAccess = is_string($option) && $option !== '' ? $option : $this->defaultSiteAccess;
            $allRows = $this->classify($this->collector->collect($siteAccess));
            $rows = $this->filter($allRows, self::list($input->getOption('only')), self::list($input->getOption('except')));
            $counts = array_count_values(array_column($rows, 'status')) + array_fill_keys(self::STATUSES, 0);
            $section = ['rows' => $rows, 'counts' => $counts, 'views' => $this->hasViewReferences($allRows)];
            $sections[$siteAccess] = $section;
            $failed = $counts[self::MISSING] > 0
                || $counts[self::BUNDLE] > 0
                || ($input->getOption('strict') && $counts[self::STOCK] > 0);

            if ($input->getOption('format') === 'json') {
                $output->writeln(self::JSON_MARKER . json_encode($section, JSON_THROW_ON_ERROR), OutputInterface::OUTPUT_RAW);
            } else {
                $this->printSection($io, $siteAccess, $section);
            }
        }

        $report = $input->getOption('report');
        if (is_string($report) && $report !== '' && ($sections !== [] || $failures !== [])) {
            $this->writeReport($report, $sections, $failures);
            if ($input->getOption('format') !== 'json') {
                $io->writeln(sprintf('Coverage matrix written to %s', $report));
            }
        }

        return $failed ? Command::FAILURE : Command::SUCCESS;
    }

    /**
     * @param array{rows: list<array{source: string, template: string, status: string, resolved: string}>, counts: array<string, int>, views: bool} $section
     */
    private function printSection(SymfonyStyle $io, string $siteAccess, array $section): void
    {
        $counts = $section['counts'];
        $io->title(sprintf('Template coverage for siteaccess "%s"', $siteAccess));
        $io->table(['source', 'template', 'status', 'resolved'], array_map(static fn (array $row): array => [$row['source'], $row['template'], $row['status'], $row['resolved']], $section['rows']));
        $io->writeln(sprintf(
            'helse: %d, stock: %d, bundle: %d, library: %d, alias: %d, missing: %d',
            $counts[self::HELSE],
            $counts[self::STOCK],
            $counts[self::BUNDLE],
            $counts[self::LIBRARY],
            $counts[self::ALIAS],
            $counts[self::MISSING],
        ));
        // Judged before filtering: a scoped run is not a sign of a wrong siteaccess name.
        if (!$section['views']) {
            $io->warning(sprintf('No content_view or location_view templates found for siteaccess "%s". Is the siteaccess name right?', $siteAccess));
        }
    }

    /**
     * Runs the check for one siteaccess in a process that starts in that siteaccess, so the design engine resolves
     * `@ibexadesign/` against that siteaccess' design list, and nothing is memoised between siteaccesses.
     *
     * @return array{int, array{rows: list<array{source: string, template: string, status: string, resolved: string}>, counts: array<string, int>, views: bool}|null}
     */
    private function runSiteAccess(string $siteAccess, InputInterface $input): array
    {
        $arguments = [self::NAME, '--siteaccess=' . $siteAccess, '--format=json'];
        foreach (['only', 'except'] as $name) {
            if (is_string($input->getOption($name)) && $input->getOption($name) !== '') {
                $arguments[] = sprintf('--%s=%s', $name, $input->getOption($name));
            }
        }
        if ($input->getOption('strict')) {
            $arguments[] = '--strict';
        }
        $env = $input->hasParameterOption(['--env', '-e']) ? $input->getParameterOption(['--env', '-e']) : null;
        if (is_string($env) && $env !== '') {
            $arguments[] = '--env=' . $env;
        }
        if ($input->hasParameterOption('--no-debug')) {
            $arguments[] = '--no-debug';
        }

        [$exitCode, $stdout] = ($this->runner ?? $this->processRunner(...))($arguments);
        foreach (preg_split('/\R/', $stdout) ?: [] as $line) {
            if (str_starts_with($line, self::JSON_MARKER)) {
                $section = json_decode(substr($line, strlen(self::JSON_MARKER)), true);

                return [$exitCode, is_array($section) && isset($section['rows'], $section['counts']) ? $section + ['views' => true] : null];
            }
        }

        return [$exitCode === Command::SUCCESS ? Command::FAILURE : $exitCode, null];
    }

    /**
     * @param list<string> $arguments console arguments after the script
     *
     * @return array{int, string}
     */
    private function processRunner(array $arguments): array
    {
        $console = is_file($this->projectDir . '/bin/console') ? $this->projectDir . '/bin/console' : (string)($_SERVER['argv'][0] ?? 'bin/console');
        $process = new Process([PHP_BINARY, $console, ...$arguments], $this->projectDir);
        $process->setTimeout(null);
        $process->run();

        return [(int)$process->getExitCode(), $process->getOutput()];
    }

    /**
     * @param list<TemplateReference> $references
     *
     * @return list<array{source: string, template: string, status: string, resolved: string}>
     */
    private function classify(array $references): array
    {
        $rows = [];
        foreach ($references as $reference) {
            $status = $this->status($reference->template);
            $resolved = '';
            if ($status === self::MISSING) {
                // A block-only view type Helse draws with another view's template is a design decision, not a gap.
                $resolved = $this->fallbackLoader?->aliasTarget($reference->template) ?? '';
                if ($resolved !== '') {
                    $status = self::ALIAS;
                }
            }
            if ($status === self::STOCK && str_starts_with($reference->source, 'field_templates.') && isset(self::STOCK_FIELD_LIBRARIES[$reference->template])) {
                $status = self::LIBRARY;
            }
            if ($status === self::BUNDLE && self::isLibrarySource($reference->source)) {
                $status = self::LIBRARY;
            }
            // `stock` too: on a siteaccess whose design lists the admin theme (the portal), the admin template answers.
            if (in_array($status, [self::STOCK, self::BUNDLE, self::MISSING], true) && self::matches(self::BACK_OFFICE_SOURCES, $reference->source)) {
                $status = self::LIBRARY;
            }
            if ($status === self::MISSING && (self::UPSTREAM_DEFECTS[$reference->source] ?? null) === $reference->template) {
                $status = self::LIBRARY;
            }
            $rows[$reference->source . "\0" . $reference->template] = [
                'source' => $reference->source,
                'template' => $reference->template,
                'status' => $status,
                'resolved' => $resolved,
            ];
        }
        ksort($rows);

        return array_values($rows);
    }

    /**
     * @param list<array{source: string, template: string, status: string, resolved: string}> $rows
     * @param list<string> $only
     * @param list<string> $except
     *
     * @return list<array{source: string, template: string, status: string, resolved: string}>
     */
    private function filter(array $rows, array $only, array $except): array
    {
        return array_values(array_filter($rows, static function (array $row) use ($only, $except): bool {
            // A prefix matches whole dotted segments: `content_view.card` is the card view type, not `card_dark`.
            if ($only !== [] && array_filter($only, static fn (string $prefix): bool => $row['source'] === $prefix || str_starts_with($row['source'], rtrim($prefix, '.') . '.')) === []) {
                return false;
            }

            return array_filter($except, static fn (string $glob): bool => fnmatch($glob, $row['source'])) === [];
        }));
    }

    /**
     * @return list<string>
     */
    private static function list(mixed $option): array
    {
        return is_string($option) ? array_values(array_filter(array_map('trim', explode(',', $option)), static fn (string $item): bool => $item !== '')) : [];
    }

    private static function isLibrarySource(string $source): bool
    {
        return self::matches(self::LIBRARY_SOURCES, $source);
    }

    /**
     * @param list<string> $globs
     */
    private static function matches(array $globs, string $source): bool
    {
        return array_filter($globs, static fn (string $glob): bool => fnmatch($glob, $source)) !== [];
    }

    private function status(string $template): string
    {
        if (!$this->designLoader->exists($template)) {
            return self::MISSING;
        }

        $path = realpath($this->designLoader->getSourceContext($template)->getPath());
        if ($path !== false && $this->helseThemeOf($path) !== null) {
            return self::HELSE;
        }

        if (!str_starts_with($template, self::DESIGN_NAMESPACE) || $path === false) {
            return self::BUNDLE;
        }

        $appTheme = $this->appLevelThemeOf($path);
        if ($appTheme !== null) {
            return $this->isHelseOverride($appTheme, true) ? self::HELSE : self::STOCK;
        }

        if (preg_match(self::THEME_PATH_PATTERN, $path, $match) !== 1) {
            return self::BUNDLE;
        }

        return $this->isHelseOverride($match[1], false) ? self::HELSE : self::STOCK;
    }

    /**
     * Prospect themes are Helse's own front layer wherever they live; a `helse*` theme counts only at app level,
     * where the project overrides the bundle's templates on purpose.
     */
    private function isHelseOverride(string $theme, bool $appLevel): bool
    {
        return in_array($theme, $this->prospectThemes, true)
            || ($appLevel && str_starts_with($theme, self::HELSE_THEME_PREFIX));
    }

    /** Theme name when $path is inside `<twig.default_path>/themes/<theme>/`, the design engine's app-level themes. */
    private function appLevelThemeOf(string $path): ?string
    {
        $root = realpath(($this->twigDefaultPath ?? $this->projectDir . '/templates') . '/themes');
        if ($root === false || !str_starts_with($path, $root . \DIRECTORY_SEPARATOR)) {
            return null;
        }
        $relative = substr($path, strlen($root) + 1);
        $separator = strpos($relative, \DIRECTORY_SEPARATOR);

        return $separator === false ? null : substr($relative, 0, $separator);
    }

    /**
     * @param list<array{source: string, template: string, status: string, resolved: string}> $rows
     */
    private function hasViewReferences(array $rows): bool
    {
        foreach ($rows as $row) {
            foreach (self::VIEW_SOURCES as $prefix) {
                if (str_starts_with($row['source'], $prefix)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function helseThemeOf(string $path): ?string
    {
        foreach (self::HELSE_THEMES as $theme) {
            $root = realpath(self::THEMES_DIR . '/' . $theme);
            if ($root !== false && str_starts_with($path, $root . \DIRECTORY_SEPARATOR)) {
                return $theme;
            }
        }

        return null;
    }

    /**
     * One siteaccess keeps the flat layout; several get a `Siteaccess` section each.
     *
     * @param array<string, array{rows: list<array{source: string, template: string, status: string, resolved: string}>, counts: array<string, int>, views?: bool}> $sections
     * @param list<string> $failures siteaccesses whose run produced no result
     */
    private function writeReport(string $file, array $sections, array $failures = []): void
    {
        $names = [...array_map('strval', array_keys($sections)), ...$failures];
        $multiple = count($names) > 1;
        $lines = [
            '# Helse template coverage matrix',
            '',
            sprintf('Generated by `php bin/console %s %s --report=…`. Do not edit by hand: re-run the command.', self::NAME, count($names) > 1 ? '--siteaccesses=' . implode(',', $names) : '--siteaccess=' . ($names[0] ?? '')),
            '',
            ...self::caseInsensitivityNote(),
            '`helse`: a Helse theme ships the template, or a project override does (a prospect theme from `ibexa.design_helse.prospect_themes`, or app-level `templates/themes/helse*`). `stock`: resolved in another theme of the design list (storefront, standard). `bundle`: a bundle template outside any theme (not under `@ibexadesign/`, or not in a bundle\'s `views/themes/<theme>/` or the app-level `templates/themes/<theme>/` directory); it renders the bundle\'s unstyled markup inside a Helse page, so it fails the check like `missing`. `library`: a `bundle` template in a source that is not a page Helse restyles (other bundles\' `field_templates` block libraries, the `text_linked`, `asset_image` and `content_query_field` defaults that keep core\'s value, and `user_invitation.templates.*`, a bundle path that is not themable and reached only from the admin invitation flow), a back-office-only view, or a known upstream configuration defect (`content_view.teaser.default`, which prototype-design-creamy points at the non-design path `@ibexa/teaser/default.html.twig`); reported, does not fail. `alias`: a block-only view type (`card_tall`, `carousel`, `targeting`, …) that Helse draws with another view\'s template (`FallbackLoader::VIEW_TYPE_ALIASES`); the template it resolves to is in brackets; does not fail. `missing`: nothing resolves it; at runtime the styled `_fallback/` template renders instead.',
        ];

        foreach ($sections as $siteAccess => $section) {
            $level = $multiple ? '###' : '##';
            if ($multiple) {
                array_push($lines, '', '## Siteaccess `' . $siteAccess . '`');
            }
            array_push($lines, '', '| status | count |', '| --- | ---: |');
            foreach (self::STATUSES as $status) {
                $lines[] = sprintf('| %s | %d |', $status, $section['counts'][$status]);
            }

            $groups = [];
            foreach ($section['rows'] as $row) {
                $groups[self::group($row['source'])][] = $row;
            }
            ksort($groups);

            foreach ($groups as $group => $groupRows) {
                array_push($lines, '', $level . ' ' . $group, '', '| source | template | status |', '| --- | --- | --- |');
                foreach ($groupRows as $row) {
                    $lines[] = sprintf('| %s | `%s` | %s |', $row['source'], $row['template'], $row['status'] . ($row['resolved'] !== '' ? sprintf(' (`%s`)', $row['resolved']) : ''));
                }
            }
        }

        foreach ($failures as $name) {
            array_push($lines, '', '## Siteaccess `' . $name . '`', '', $name . ': failed');
        }

        foreach (self::INVENTORIES as $title => $glob) {
            array_push($lines, ...$this->inventory($title, $glob));
        }

        $directory = dirname($file);
        if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
            throw new \RuntimeException(sprintf('Cannot create directory "%s".', $directory));
        }
        file_put_contents($file, implode("\n", $lines) . "\n");
    }

    /**
     * Template paths of another theme (paths only, never content), each marked present when a Helse theme has a
     * template at the same path, which is how Helse overrides or replaces it.
     *
     * @return list<string>
     */
    private function inventory(string $title, string $glob): array
    {
        $roots = glob($this->projectDir . '/' . $glob, GLOB_BRACE | GLOB_ONLYDIR) ?: [];
        if ($roots === []) {
            return [];
        }

        $lines = [
            '',
            sprintf('## %s theme inventory', $title),
            '',
            sprintf('Every template path of the %s theme(s), relative to the theme root, and whether a Helse theme has the same path.', $title),
        ];
        sort($roots);
        foreach ($roots as $root) {
            array_push($lines, '', '### ' . basename($root), '', '| template | status | helse theme |', '| --- | --- | --- |');
            $finder = (new Finder())->files()->in($root)->name('*.twig')->sortByName();
            foreach ($finder as $file) {
                $path = str_replace(\DIRECTORY_SEPARATOR, '/', $file->getRelativePathname());
                $theme = $this->helseThemeHaving($path);
                $lines[] = sprintf('| `%s` | %s | %s |', $path, $theme !== null ? 'present' : 'absent', $theme ?? '');
            }
        }

        return $lines;
    }

    private function helseThemeHaving(string $path): ?string
    {
        foreach (self::HELSE_THEMES as $theme) {
            if (is_file(self::THEMES_DIR . '/' . $theme . '/' . $path)) {
                return $theme;
            }
        }

        return null;
    }

    /**
     * The status of a template whose name differs from a shipped one only in case depends on the filesystem of the
     * machine that generated the report, so say which it was.
     *
     * @return list<string>
     */
    private static function caseInsensitivityNote(): array
    {
        if (!file_exists(strtoupper(__FILE__))) {
            return [];
        }

        return [
            'This report was generated on a case-insensitive filesystem (macOS), where `@ibexadesign/security/login.html.twig` matches a differently-cased template path outside any theme and shows as `bundle`; on a case-sensitive filesystem the result can differ.',
            '',
        ];
    }

    private static function group(string $source): string
    {
        $segments = explode('.', $source);

        return match (true) {
            in_array($segments[0], ['pagelayout', 'page_layout'], true) => 'pagelayout',
            str_ends_with($segments[0], '_view') => $segments[0] . '.' . ($segments[1] ?? ''),
            $segments[0] === 'content_view_defaults' => 'content_view_defaults.' . ($segments[1] ?? ''),
            in_array($segments[0], ['block', 'layout', 'field_templates', 'richtext', 'storefront', 'portal'], true) => $segments[0],
            default => 'settings',
        };
    }
}
