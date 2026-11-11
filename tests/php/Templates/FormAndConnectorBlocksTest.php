<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\Tests\DesignHelse\Twig\FakeContent;
use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;

/**
 * Stock templates these replace, and the variables they read (Cohesivo 5, v6d):
 *  - form (ibexa/form-builder `blocks/form.html.twig`): `locationId`, `contentId`, `block_class`, `block_style`;
 *    tags the response `relation-location-<id>` and renders `ibexa_content::viewAction` with the `embed` view.
 *  - user/profile (prototype-page `blocks/user/profile.html.twig`): no attributes; reads `prototype_member_get_current()`
 *    and `ibexa_current_user().content` (first_name, last_name, every other user field, image).
 *  - seenthis (connector-seenthis `blocks/seenthis/default.html.twig`): `video_id`, `tracker_id`, the "1"/"0" selects
 *    `big_play_button autoplay muted play_button mute_button loop include_audio`, `loop_count`, `block_id`; loads
 *    `https://video.seenthis.se/v2/player/92/player.js` and calls `new SeenthisPlayer('#seenthis-player-<id>', video, tracker, options)`.
 *  - qualifio (connector-qualifio `blocks/qualifio/default.html.twig`): `url` (set only when the campaign resolves),
 *    `width`, `height`; an iframe plus the editor's `block_style` printed raw.
 */
final class FormAndConnectorBlocksTest extends TemplateTestCase
{
    private const FORM = '@ibexadesign/blocks/form.html.twig';
    private const PROFILE = '@ibexadesign/blocks/user/profile.html.twig';
    private const SEENTHIS = '@ibexadesign/blocks/seenthis/default.html.twig';
    private const QUALIFIO = '@ibexadesign/blocks/qualifio/default.html.twig';

    private static function formContent(): FakeContent
    {
        return FakeContent::create('form', ['form' => ['type' => 'ibexa_form']], ['id' => 411, 'name' => 'Contact Us', 'locationId' => 412]);
    }

    /**
     * @param list<array<string, mixed>> $rendered every `render()` call, as the controller reference it received
     * @param list<mixed> $tags
     *
     * @return array<string, callable>
     */
    private static function formFunctions(array &$rendered = [], array &$tags = [], bool $gone = false): array
    {
        return [
            'helse_content_from_id' => static fn (mixed $id): ?object => !$gone && (int)$id === 411 ? self::formContent() : null,
            'render' => static function (mixed $reference) use (&$rendered): string {
                $rendered[] = $reference;

                return '<form data-stub="embedded-form"></form>';
            },
            'ibexa_http_cache_tag_relation_location_ids' => static function (mixed $ids) use (&$tags): string {
                $tags[] = $ids;

                return '';
            },
        ];
    }

    public function testFormSitsInsideTheFormBlockPanel(): void
    {
        $rendered = [];
        $tags = [];
        $html = $this->render(self::FORM, ['block_id' => 3, 'contentId' => 411, 'locationId' => 412], self::formFunctions($rendered, $tags));

        self::assertMatchesRegularExpression('{class="form-block"[^>]*>\s*<form data-stub="embedded-form">}', $html);
        self::assertStringContainsString('block--form', $html);
        self::assertSame(
            [['controller' => 'ibexa_content::viewAction', 'params' => ['contentId' => 411, 'locationId' => 412, 'viewType' => 'embed']]],
            $rendered
        );
        self::assertSame([[412]], $tags);
    }

    public function testFormWhoseContentIsGoneIsTheWrapperOnly(): void
    {
        $rendered = [];
        foreach ([['contentId' => 411, 'locationId' => 412, 'gone' => true], ['contentId' => null], ['contentId' => 999, 'locationId' => 1], []] as $context) {
            $gone = $context['gone'] ?? false;
            unset($context['gone']);
            $html = $this->render(self::FORM, ['block_id' => 3] + $context, self::formFunctions($rendered, gone: $gone));

            self::assertStringContainsString('block--form', $html);
            self::assertStringNotContainsString('form-block', $html);
        }
        self::assertSame([], $rendered, 'No sub-request for content the visitor cannot read');
    }

    public function testFormBlockStyleGoesThroughTheAllowList(): void
    {
        $html = $this->render(self::FORM, [
            'block_id' => 3, 'contentId' => 411, 'locationId' => 412,
            'block_style' => 'margin-top: 2rem; position: fixed; } </style><script>alert(1)</script>',
        ], self::formFunctions());

        self::assertStringNotContainsString('<script', $html);
        self::assertStringNotContainsString('<style', $html);
        self::assertStringNotContainsString('position', $html);
    }

    /** @return array<string, mixed> */
    private static function memberContext(string $first = 'Anna', string $last = 'Nowak', string $email = 'anna@example.test'): array
    {
        $content = FakeContent::create('user', [
            'first_name' => ['value' => $first, 'html' => $first],
            'last_name' => ['value' => $last, 'html' => $last],
        ], ['id' => 14, 'name' => trim($first . ' ' . $last)]);

        return [
            'app' => (object)['request' => (object)['locale' => 'en', 'baseUrl' => '', 'pathInfo' => '/', 'uri' => 'https://example.test/'], 'user' => (object)['identifier' => 'anna']],
            '_current_user' => (object)['content' => $content, 'email' => $email, 'login' => 'anna'],
        ];
    }

    private function profile(array $context): string
    {
        $user = $context['_current_user'] ?? null;
        unset($context['_current_user']);

        return $this->render(self::PROFILE, ['block_id' => 5] + $context, ['ibexa_current_user' => static fn (): ?object => $user]);
    }

    public function testProfileWithoutALoggedInUserIsTheWrapperOnly(): void
    {
        $html = $this->profile([]);

        self::assertStringContainsString('block--user_profile', $html);
        self::assertStringNotContainsString('profile-card', $html);
    }

    public function testProfileShowsTheNameEmailAndInitial(): void
    {
        $html = $this->profile(self::memberContext());

        self::assertStringContainsString('profile-card', $html);
        self::assertStringContainsString('Anna Nowak', $html);
        self::assertStringContainsString('anna@example.test', $html);
        self::assertMatchesRegularExpression('{profile-card__avatar"[^>]*aria-hidden="true"[^>]*>A<}', $html);
    }

    public function testProfileWithoutNameFieldsFallsBackToTheContentName(): void
    {
        $context = self::memberContext();
        $context['_current_user']->content = FakeContent::create('user', [], ['id' => 14, 'name' => 'admin']);
        $html = $this->profile($context);

        self::assertStringContainsString('>admin<', $html);
        self::assertMatchesRegularExpression('{profile-card__avatar[^>]*>A<}', $html);
    }

    public function testProfileEscapesWhatTheUserTyped(): void
    {
        $html = $this->profile(self::memberContext('<img src=x onerror=alert(1)>', 'O\'Neil', '"><script>x</script>@example.test'));

        self::assertStringNotContainsString('<img', $html);
        self::assertStringNotContainsString('<script', $html);
    }

    private function seenthis(array $context): string
    {
        return $this->render(self::SEENTHIS, ['block_id' => 7] + $context);
    }

    public function testSeenthisShowsThePlaceholderAndTheMountPointUntilThePlayerBuildsIt(): void
    {
        $html = $this->seenthis([
            'video_id' => 'vid-123', 'tracker_id' => 'trk-456', 'autoplay' => '1', 'muted' => '1', 'loop' => '0',
            'big_play_button' => '1', 'play_button' => '0', 'mute_button' => '1', 'include_audio' => '0', 'loop_count' => '3',
            'block_name' => 'Spring campaign',
        ]);

        self::assertStringContainsString('block--seenthis', $html);
        self::assertStringContainsString('data-video-id="vid-123"', $html);
        self::assertStringContainsString('data-tracker-id="trk-456"', $html);
        self::assertStringContainsString('id="seenthis-player-7"', $html);
        self::assertStringContainsString('seenthis__placeholder', $html);
        self::assertStringContainsString('seenthis.eyebrow', $html);
        self::assertStringContainsString('Spring campaign', $html);
        self::assertStringContainsString('seenthis.videoId', $html);
        self::assertStringContainsString('vid-123', $html);
    }

    public function testSeenthisKeepsTheConnectorsPlayerScriptAndConstructor(): void
    {
        $html = $this->seenthis(['video_id' => 'v', 'tracker_id' => 't']);

        self::assertStringContainsString('<script src="https://video.seenthis.se/v2/player/92/player.js"></script>', $html);
        self::assertStringContainsString('new SeenthisPlayer(', $html);
        self::assertStringContainsString('ibexa-post-update-blocks-preview', $html);
    }

    public function testSeenthisMapsTheSelectFlagsLikeTheStockTemplate(): void
    {
        $html = $this->seenthis([
            'video_id' => 'v', 'tracker_id' => 't', 'autoplay' => '1', 'muted' => '0', 'loop' => '1', 'loop_count' => '3',
            'big_play_button' => '1', 'play_button' => '1', 'mute_button' => '1', 'include_audio' => '',
        ]);

        preg_match('{data-options="([^"]*)"}', $html, $m);
        $options = json_decode(html_entity_decode($m[1]), true);
        self::assertTrue($options['autoplay']);
        self::assertFalse($options['muted']);
        self::assertFalse($options['includeAudio']);
        self::assertTrue($options['loop']);
        self::assertEquals(3, $options['loopCount']);

        $once = $this->seenthis(['video_id' => 'v', 'tracker_id' => 't', 'loop_count' => '1']);
        preg_match('{data-options="([^"]*)"}', $once, $m);
        self::assertArrayNotHasKey('loopCount', json_decode(html_entity_decode($m[1]), true));
    }

    public function testSeenthisWithoutAVideoIdIsTheWrapperOnly(): void
    {
        foreach ([['video_id' => ''], ['video_id' => '  '], ['video_id' => null], []] as $context) {
            $html = $this->seenthis($context + ['tracker_id' => 't']);

            self::assertStringContainsString('block--seenthis', $html);
            self::assertStringNotContainsString('data-video-id', $html);
            self::assertStringNotContainsString('<script', $html);
        }
    }

    public function testSeenthisCannotBreakOutOfItsAttributesOrScript(): void
    {
        $html = $this->seenthis([
            'video_id' => '"><script>alert(1)</script>', 'tracker_id' => "'</script><script>alert(2)",
            'block_style' => '</style><script>alert(3)</script>',
        ]);

        self::assertSame(2, preg_match_all('{<script\b}', $html), 'Only the connector\'s player script and the constructor call');
        self::assertStringNotContainsString('<script>alert', $html);
        self::assertStringNotContainsString('<style', $html);
    }

    public function testQualifioWithACampaignUrlIsTheHelseFrame(): void
    {
        $html = $this->render(self::QUALIFIO, ['block_id' => 9, 'url' => 'https://qualifio.example/campaign/1', 'width' => '80%', 'height' => '900']);

        self::assertStringContainsString('block--qualifio', $html);
        self::assertStringContainsString('rt-frame__iframe', $html);
        self::assertStringContainsString('src="https://qualifio.example/campaign/1"', $html);
        self::assertStringContainsString('width: 80%; height: 900px', $html);
    }

    public function testQualifioDefaultsTheStockHeightAndShowsNothingWithoutUrl(): void
    {
        $html = $this->render(self::QUALIFIO, ['block_id' => 9, 'url' => 'https://qualifio.example/c', 'width' => 'px', 'height' => '%']);
        self::assertStringContainsString('width: 100%; height: 600px', $html);

        foreach ([[], ['url' => ''], ['url' => null]] as $context) {
            $html = $this->render(self::QUALIFIO, ['block_id' => 9] + $context);

            self::assertStringContainsString('block--qualifio', $html);
            self::assertStringNotContainsString('iframe', $html);
            self::assertStringNotContainsString('rt-placeholder', $html);
        }
    }

    public function testQualifioDoesNotFrameAScriptUrlOrPrintBlockStyleRaw(): void
    {
        $html = $this->render(self::QUALIFIO, ['block_id' => 9, 'url' => "java\tscript:alert(1)", 'block_style' => '</style><script>x</script>']);

        self::assertStringNotContainsString('<iframe', $html);
        self::assertStringNotContainsString('<script', $html);
        self::assertStringNotContainsString('<style', $html);
    }

    public function testFormRendersAndTagsTheMainLocationThatWasChecked(): void
    {
        $rendered = [];
        $tags = [];
        $html = $this->render(self::FORM, ['block_id' => 3, 'contentId' => 411, 'locationId' => 999], self::formFunctions($rendered, $tags));

        self::assertStringContainsString('form-block', $html);
        self::assertSame(412, $rendered[0]['params']['locationId']);
        self::assertSame([[412]], $tags);
    }
}
