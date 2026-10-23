<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Finder\Finder;
use Twig\Environment;
use Twig\Error\SyntaxError;
use Twig\Loader\ArrayLoader;
use Twig\Source;
use Twig\Token;

/**
 * Guards against literal UI text in templates: a word typed into the markup shows up untranslated on every
 * non-English siteaccess.
 *
 * Each template is lexed with the Twig lexer and only its TEXT tokens (the literal markup) are inspected, so
 * Twig expressions, tags and comments are never flagged. Between two TEXT tokens a placeholder stands for the
 * Twig code that was there, which keeps tags split by expressions (`<a href="{{ url }}" title="Close">`) and line
 * numbers intact. `<script>`, `<style>` and HTML comments are dropped, then:
 *  - `aria-label`, `title`, `alt` and `placeholder` values that contain letters outside Twig code are reported;
 *  - all tags are stripped (class names, `data-*`, SVG path data) and any remaining letters are reported.
 *
 * A line containing `{# helse:raw-ok #}` is exempt, for brand words such as the HELSE wordmark.
 */
#[AsCommand(name: self::NAME, description: 'Reports literal UI text in Helse templates that should be a translation key')]
final class LintRawTextCommand extends Command
{
    public const string NAME = 'helse:lint:raw-text';

    public const string EXEMPT_MARKER = '{# helse:raw-ok #}';

    private const string DEFAULT_PATH = __DIR__ . '/../../bundle/Resources/views/themes';

    /** Stands in for Twig code in the reconstructed markup; never part of a template. */
    private const string CODE = "\u{1}";

    private const string ATTRIBUTE_PATTERN = '#(?<![\w-])(aria-label|title|alt|placeholder)\s*=\s*(?:"([^"]*)"|\'([^\']*)\')#i';

    protected function configure(): void
    {
        $this->addOption('path', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Template file or directory to lint (default: the Helse themes)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        /** @var string[] $paths */
        $paths = $input->getOption('path') ?: [self::DEFAULT_PATH];
        $twig = new Environment(new ArrayLoader());

        $findings = [];
        $count = 0;
        foreach ($this->files($paths) as $path) {
            ++$count;
            $display = $this->displayPath($path);
            try {
                foreach ($this->lint($twig, (string)file_get_contents($path), $path) as [$line, $text]) {
                    $findings[] = sprintf('%s:%d: %s', $display, $line, $text);
                }
            } catch (SyntaxError $e) {
                $findings[] = sprintf('%s:%d: does not lex: %s', $display, $e->getTemplateLine(), $e->getRawMessage());
            }
        }

        $io->title('Helse raw text');
        if ($findings !== []) {
            $io->error(sprintf('%d literal texts in %d templates; use a `helse` translation key or mark the line %s', count($findings), $count, self::EXEMPT_MARKER));
            $io->listing($findings);

            return self::FAILURE;
        }

        $io->success(sprintf('No literal UI text in %d templates.', $count));

        return self::SUCCESS;
    }

    /**
     * @return list<array{int, string}> line number and offending text
     */
    private function lint(Environment $twig, string $code, string $path): array
    {
        $markup = $this->markup($twig, $code, $path);
        $sourceLines = preg_split('/\R/', $code) ?: [];
        $exempt = static fn (int $line): bool => str_contains($sourceLines[$line - 1] ?? '', self::EXEMPT_MARKER);

        // Script and style bodies are code, HTML comments are not shown; blank them but keep their newlines.
        $markup = (string)preg_replace_callback(
            '#<script\b.*?</script\s*>|<style\b.*?</style\s*>|<!--.*?-->#is',
            static fn (array $m): string => self::blank($m[0]),
            $markup,
        );

        $findings = [];
        preg_match_all(self::ATTRIBUTE_PATTERN, $markup, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($matches as $match) {
            $value = ($match[2][0] ?? '') !== '' ? $match[2][0] : ($match[3][0] ?? '');
            $line = substr_count($markup, "\n", 0, $match[0][1]) + 1;
            if (self::hasLetters(str_replace(self::CODE, ' ', $value)) && !$exempt($line)) {
                $findings[] = [$line, str_replace(self::CODE, '{{…}}', $match[0][0])];
            }
        }

        // Tags (with their class names, data-* attributes and SVG path data) are not visible text.
        $text = (string)preg_replace_callback('#<[^<>]*>#s', static fn (array $m): string => self::blank($m[0]), $markup);
        $text = (string)preg_replace('/&(?:[a-z][a-z0-9]*|#\d+|#x[0-9a-f]+);/i', ' ', $text);
        foreach (explode("\n", $text) as $index => $lineText) {
            $lineText = trim(str_replace(self::CODE, ' ', $lineText));
            if (self::hasLetters($lineText) && !$exempt($index + 1)) {
                $findings[] = [$index + 1, $lineText];
            }
        }

        usort($findings, static fn (array $a, array $b): int => $a[0] <=> $b[0]);

        return $findings;
    }

    /**
     * Rebuilds the template's literal markup from its TEXT tokens, with a placeholder for the Twig code between
     * them and the newlines that code spanned, so offsets map back to source lines.
     */
    private function markup(Environment $twig, string $code, string $path): string
    {
        $stream = $twig->tokenize(new Source($code, basename($path), $path));
        $markup = '';
        $line = 1;
        while (!$stream->isEOF()) {
            $token = $stream->next();
            if (!$token->test(Token::TEXT_TYPE)) {
                continue;
            }
            $value = (string)$token->getValue();
            $markup .= self::CODE . str_repeat("\n", max(0, $token->getLine() - $line)) . $value;
            $line = max($line, $token->getLine()) + substr_count($value, "\n");
        }

        return $markup . self::CODE;
    }

    private static function blank(string $text): string
    {
        return (string)preg_replace('/[^\n]/', ' ', $text);
    }

    private static function hasLetters(string $text): bool
    {
        return preg_match('/\p{L}/u', $text) === 1;
    }

    /**
     * @param string[] $paths
     *
     * @return iterable<string>
     */
    private function files(array $paths): iterable
    {
        foreach ($paths as $path) {
            if (is_file($path)) {
                yield $path;
                continue;
            }
            foreach ((new Finder())->files()->in($path)->name('*.twig')->sortByName() as $file) {
                yield $file->getPathname();
            }
        }
    }

    private function displayPath(string $path): string
    {
        $real = realpath($path) ?: $path;
        $base = realpath(self::DEFAULT_PATH);

        return $base !== false && str_starts_with($real, $base . \DIRECTORY_SEPARATOR) ? substr($real, strlen($base) + 1) : $real;
    }
}
