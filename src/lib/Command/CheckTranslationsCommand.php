<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Command;

use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Bridge\Twig\Translation\TwigExtractor;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Translation\Exception\ExceptionInterface as TranslationException;
use Symfony\Component\Translation\Loader\XliffFileLoader;
use Symfony\Component\Translation\MessageCatalogue;
use Twig\Environment;
use Twig\Error\Error as TwigError;
use Twig\Loader\ArrayLoader;
use Twig\Source;
use Twig\TokenParser\TokenParserInterface;
use Twig\TwigFilter;
use Twig\TwigFunction;
use Twig\TwigTest;

/**
 * Guards against untranslated UI text: every key a Helse template translates must exist in all ten catalogues,
 * and every key of the English source catalogue must exist in the other nine.
 *
 * Keys are extracted with Symfony's TwigExtractor, which honours `{% trans_default_domain %}`; a key extracted into
 * any domain other than `helse` means a template forgot to declare the domain and would render the raw key.
 *
 * Templates are parsed by a private Twig environment that accepts any function, filter, test or tag, so the check
 * runs without Cohesivo or the storefront installed. TwigExtractor skips templates it cannot parse, so parse errors
 * are reported here instead of silently hiding their keys.
 *
 * Keys built at runtime from a literal prefix (`('footer.social.' ~ network)|trans`) cannot be extracted; English
 * keys under such a prefix count as used.
 */
#[AsCommand(name: self::NAME, description: 'Checks that every Helse translation key exists in all ten locales')]
final class CheckTranslationsCommand extends Command
{
    public const string NAME = 'helse:check:translations';

    public const string DOMAIN = 'helse';
    public const string SOURCE_LOCALE = 'en';
    public const array LOCALES = ['en', 'de', 'fr', 'es', 'da', 'nl', 'no', 'sv', 'pl', 'it'];

    private const string DEFAULT_TEMPLATES_DIR = __DIR__ . '/../../bundle/Resources/views/themes';
    private const string DEFAULT_TRANSLATIONS_DIR = __DIR__ . '/../../bundle/Resources/translations';

    private const string DYNAMIC_PREFIX_PATTERN = "#\\(\\s*'([A-Za-z0-9_.]+\\.)'\\s*~[^)]*\\)\\s*\\|\\s*trans\\b#";

    /**
     * `with { label: 'x.y' }` hashes: a key handed to an included template that translates it later
     * (`{{ label|trans }}`), which the extractor cannot follow. Only arguments named like text count, and only
     * dotted lower-case literals, which is how every Helse key looks.
     */
    private const string WITH_HASH_PATTERN = '#\\bwith\\s*\\{([^}]*)\\}#';
    private const string TEXT_ARGUMENT_PATTERN = "#\\b[A-Za-z0-9_]*(?:label|title|text|key)\\s*:\\s*'([^']*)'#i";
    private const string KEY_PATTERN = '#^[a-z0-9_]+(\\.[a-z0-9_]+)+$#';

    private readonly string $templatesDir;

    private readonly string $translationsDir;

    public function __construct(?string $templatesDir = null, ?string $translationsDir = null)
    {
        $this->templatesDir = $templatesDir ?? self::DEFAULT_TEMPLATES_DIR;
        $this->translationsDir = $translationsDir ?? self::DEFAULT_TRANSLATIONS_DIR;

        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $errors = [];

        $twig = $this->createTwig();
        $extracted = new MessageCatalogue(self::SOURCE_LOCALE);
        $extractor = new TwigExtractor($twig);
        $dynamicPrefixes = [];

        $templates = (new Finder())->files()->in($this->templatesDir)->name('*.twig')->sortByName();
        foreach ($templates as $file) {
            $code = (string)file_get_contents($file->getPathname());
            try {
                $twig->parse($twig->tokenize(new Source($code, $file->getRelativePathname(), $file->getPathname())));
            } catch (TwigError $e) {
                $errors[] = sprintf('%s does not parse: %s', $file->getRelativePathname(), $e->getRawMessage());
                continue;
            }
            $extractor->extract($file->getPathname(), $extracted);
            foreach (self::passedKeys($code) as $key) {
                $extracted->set($key, $key, self::DOMAIN);
            }
            if (preg_match_all(self::DYNAMIC_PREFIX_PATTERN, $code, $m)) {
                array_push($dynamicPrefixes, ...$m[1]);
            }
        }

        foreach ($extracted->getDomains() as $domain) {
            if ($domain !== self::DOMAIN) {
                foreach (array_keys($extracted->all($domain)) as $key) {
                    $errors[] = sprintf('"%s" is translated in domain "%s": add {%% trans_default_domain \'helse\' %%} to its template', $key, $domain);
                }
            }
        }

        $catalogues = [];
        foreach (self::LOCALES as $locale) {
            $path = sprintf('%s/%s.%s.xlf', $this->translationsDir, self::DOMAIN, $locale);
            try {
                $catalogues[$locale] = (new XliffFileLoader())->load($path, $locale, self::DOMAIN)->all(self::DOMAIN);
            } catch (TranslationException $e) {
                $errors[] = sprintf('Catalogue %s cannot be loaded: %s', $path, $e->getMessage());
                $catalogues[$locale] = [];
            }
        }

        $used = array_keys($extracted->all(self::DOMAIN));
        foreach ($used as $key) {
            foreach (self::LOCALES as $locale) {
                if (!isset($catalogues[$locale][$key])) {
                    $errors[] = sprintf('"%s" is used in a template but missing in %s', $key, $locale);
                }
            }
        }

        $english = array_keys($catalogues[self::SOURCE_LOCALE]);
        foreach ($english as $key) {
            foreach (self::LOCALES as $locale) {
                if ($locale !== self::SOURCE_LOCALE && !isset($catalogues[$locale][$key]) && !in_array($key, $used, true)) {
                    $errors[] = sprintf('"%s" exists in en but is missing in %s', $key, $locale);
                }
            }
        }

        $unused = array_filter(
            array_diff($english, $used),
            static fn (string $key): bool => !self::hasPrefix($key, $dynamicPrefixes),
        );

        $io->title('Helse translations');
        $io->text(sprintf('%d keys used in templates, %d keys in en, %d locales', count($used), count($english), count(self::LOCALES)));

        if ($unused !== []) {
            $io->warning(array_merge(['Keys in en that no template uses:'], array_values($unused)));
        }

        if ($errors !== []) {
            $io->error(sprintf('%d translation problems', count($errors)));
            $io->listing($errors);

            return self::FAILURE;
        }

        $io->success('Every key exists in all locales.');

        return self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private static function passedKeys(string $code): array
    {
        $keys = [];
        if (preg_match_all(self::WITH_HASH_PATTERN, $code, $hashes)) {
            foreach ($hashes[1] as $hash) {
                if (preg_match_all(self::TEXT_ARGUMENT_PATTERN, $hash, $arguments)) {
                    foreach ($arguments[1] as $literal) {
                        if (preg_match(self::KEY_PATTERN, $literal) === 1) {
                            $keys[] = $literal;
                        }
                    }
                }
            }
        }

        return $keys;
    }

    /**
     * @param string[] $prefixes
     */
    private static function hasPrefix(string $key, array $prefixes): bool
    {
        foreach ($prefixes as $prefix) {
            if (str_starts_with($key, $prefix)) {
                return true;
            }
        }

        return false;
    }

    private function createTwig(): Environment
    {
        $twig = new Environment(new ArrayLoader());
        $twig->addExtension(new TranslationExtension());
        $twig->registerUndefinedFunctionCallback(static fn (string $name): TwigFunction => new TwigFunction($name, static fn (): string => ''));
        $twig->registerUndefinedFilterCallback(static fn (string $name): TwigFilter => new TwigFilter($name, static fn (mixed $value): mixed => $value));
        // Cohesivo and bundle tags (`ibexa_*`) are not installed here; skipping them keeps the rest of the file's keys.
        $twig->registerUndefinedTokenParserCallback(static fn (string $name): TokenParserInterface => new IgnoredTagTokenParser($name));
        $twig->registerUndefinedTestCallback(static fn (string $name): TwigTest => new TwigTest($name, static fn (): bool => true));

        return $twig;
    }
}
