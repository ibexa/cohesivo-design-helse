<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;

/**
 * Rich text custom tags and custom styles. Cohesivo renders each with `name`, `params` (the tag attributes), `content`
 * (the inner HTML, or null) and, when set, `align` and `id`.
 */
final class RichTextTest extends TemplateTestCase
{
    private const TAGS = '@ibexadesign/field_type/ibexa_richtext/custom_tags/';
    private const STYLES = '@ibexadesign/field_type/ibexa_richtext/custom_styles/';
    private const PROTOTYPE_TAGS = '@ibexadesign/fields/ibexa_richtext/custom_tags/';
    private const CORE_TAGS = '@ibexadesign/ibexa_richtext/custom_tags/';

    /**
     * @param array<string, mixed> $params
     * @param array<string, mixed> $extra
     * @param array<string, callable> $functions
     */
    private function tag(string $template, array $params, ?string $content = null, array $extra = [], array $functions = []): string
    {
        return $this->render($template, ['name' => basename($template, '.html.twig'), 'params' => $params, 'content' => $content] + $extra, $functions);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function youTubeUrls(): iterable
    {
        yield 'short link' => ['https://youtu.be/abc123XYZ_-', 'abc123XYZ_-'];
        yield 'watch' => ['https://www.youtube.com/watch?v=abc123XYZ_-&t=42s', 'abc123XYZ_-'];
        yield 'watch, v not first' => ['https://www.youtube.com/watch?feature=share&v=abc123XYZ_-', 'abc123XYZ_-'];
        yield 'shorts' => ['https://youtube.com/shorts/abc123XYZ_-?si=x', 'abc123XYZ_-'];
        yield 'embed' => ['https://www.youtube.com/embed/abc123XYZ_-', 'abc123XYZ_-'];
    }

    /**
     * @dataProvider youTubeUrls
     */
    public function testYouTubeEmbedsThePrivacyFriendlyPlayer(string $url, string $id): void
    {
        $html = $this->tag(self::CORE_TAGS . 'ezyoutube.html.twig', ['video_url' => $url]);

        self::assertStringContainsString('src="https://www.youtube-nocookie.com/embed/' . $id . '?autoplay=0"', $html);
        self::assertStringContainsString('title="richtext.videoTitle"', $html);
        self::assertStringContainsString('class="rt-video"', $html);
        self::assertStringContainsString('loading="lazy"', $html);
    }

    public function testYouTubeAutoplayFollowsTheAttribute(): void
    {
        $html = $this->tag(self::CORE_TAGS . 'ezyoutube.html.twig', ['video_url' => 'https://youtu.be/abc123XYZ_-', 'autoplay' => 'true']);

        self::assertStringContainsString('/embed/abc123XYZ_-?autoplay=1&amp;mute=1"', $html);
    }

    public function testYouTubeWithoutAnIdLinksToTheUrl(): void
    {
        $html = $this->tag(self::CORE_TAGS . 'ezyoutube.html.twig', ['video_url' => 'https://www.youtube.com/@helse']);

        self::assertStringNotContainsString('<iframe', $html);
        self::assertStringContainsString('href="https://www.youtube.com/@helse"', $html);
    }

    public function testYouTubeNeverPrintsAScriptUrl(): void
    {
        foreach (['javascript:alert(1)', ' JavaScript:alert(1)//youtu.be/abc123XYZ_-', 'data:text/html,x'] as $url) {
            $html = $this->tag(self::CORE_TAGS . 'ezyoutube.html.twig', ['video_url' => $url]);

            self::assertStringNotContainsString('<iframe', $html, $url);
            self::assertStringNotContainsStringIgnoringCase('javascript:', $html, $url);
            self::assertStringNotContainsString('href=', $html, $url);
        }
        self::assertSame('', trim($this->tag(self::CORE_TAGS . 'ezyoutube.html.twig', [])));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function socialTags(): iterable
    {
        yield 'eztwitter' => ['eztwitter', 'tweet_url'];
        yield 'ezfacebook' => ['ezfacebook', 'post_url'];
    }

    /**
     * @dataProvider socialTags
     */
    public function testSocialPostsAreALinkCardWithoutThirdPartyScript(string $tag, string $attribute): void
    {
        $html = $this->tag(self::CORE_TAGS . $tag . '.html.twig', [$attribute => 'https://x.com/helse/status/1']);

        self::assertStringContainsString('class="rt-link-card"', $html);
        self::assertStringContainsString('href="https://x.com/helse/status/1"', $html);
        self::assertStringContainsString('rel="noopener noreferrer"', $html);
        self::assertStringContainsString('richtext.viewPost', $html);
        self::assertStringContainsString('x.com', $html);
        self::assertStringNotContainsString('<script', $html);
    }

    /**
     * @dataProvider socialTags
     */
    public function testSocialPostsWithAMissingOrHostileUrlRenderNothing(string $tag, string $attribute): void
    {
        self::assertSame('', trim($this->tag(self::CORE_TAGS . $tag . '.html.twig', [])));
        self::assertSame('', trim($this->tag(self::CORE_TAGS . $tag . '.html.twig', [$attribute => 'javascript:alert(1)'])));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function postUrls(): iterable
    {
        yield 'x.com' => ['https://x.com/helse/status/1700116793136750874', '1700116793136750874'];
        yield 'twitter.com, query and fragment' => ['https://twitter.com/markets/status/42?s=20#top', '42'];
        yield 'mobile, statuses, trailing photo path' => ['https://mobile.twitter.com/a/statuses/7/photo/1', '7'];
        yield 'web client' => ['https://x.com/i/web/status/99', '99'];
    }

    /**
     * @dataProvider postUrls
     */
    public function testAnXPostIsAFigureForTheEmbedAroundItsLinkCard(string $url, string $id): void
    {
        $html = $this->tag(self::CORE_TAGS . 'eztwitter.html.twig', ['tweet_url' => $url]);

        self::assertMatchesRegularExpression('#^\s*<figure class="rt-tweet" data-helse="tweet" data-tweet-id="' . $id . '" data-title="richtext\.postTitle" style="--rt-tweet-width: 500px"><p class="rt-link-card-wrap">.*</figure>\s*$#s', $html);
        self::assertStringNotContainsString('<script', $html);
        self::assertStringNotContainsString('<iframe', $html);
    }

    public function testAnXPostCarriesTheEditorsOptionsAndAWidthWithinXsLimits(): void
    {
        $tag = fn (array $params): string => $this->tag(self::CORE_TAGS . 'eztwitter.html.twig', ['tweet_url' => 'https://x.com/a/status/1'] + $params);

        self::assertStringContainsString('data-hide-card data-hide-thread style="--rt-tweet-width: 400px"', $tag(['cards' => 'hidden', 'conversation' => 'none', 'width' => 400]));
        self::assertStringContainsString('--rt-tweet-width: 550px', $tag(['width' => '900']));
        self::assertStringContainsString('--rt-tweet-width: 250px', $tag(['width' => 10]));
        self::assertStringContainsString('--rt-tweet-width: 500px', $tag(['width' => '50%']));
        self::assertStringNotContainsString('data-hide', $tag(['cards' => '', 'conversation' => '']));
    }

    public function testAnXUrlWithoutAPostIdIsOnlyTheLinkCard(): void
    {
        foreach (['https://x.com/Ibexa_co', 'https://example.com/a/status/1', 'https://x.com/a/status/abc'] as $url) {
            $html = $this->tag(self::CORE_TAGS . 'eztwitter.html.twig', ['tweet_url' => $url]);

            self::assertStringNotContainsString('rt-tweet', $html, $url);
            self::assertStringContainsString('class="rt-link-card"', $html, $url);
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function facebookPostUrls(): iterable
    {
        yield 'post, tracking query dropped' => ['https://www.facebook.com/bbcnews/posts/10153308615922217?__tn__=-R', 'https://www.facebook.com/bbcnews/posts/10153308615922217'];
        yield 'mobile host, fragment' => ['https://m.facebook.com/helse/videos/123/#top', 'https://www.facebook.com/helse/videos/123'];
        yield 'permalink.php keeps its query' => ['https://facebook.com/permalink.php?story_fbid=1&id=2', 'https://www.facebook.com/permalink.php?story_fbid=1&amp;id=2'];
        yield 'share link' => ['https://www.facebook.com/share/p/AbC123/', 'https://www.facebook.com/share/p/AbC123'];
    }

    /**
     * @dataProvider facebookPostUrls
     */
    public function testAFacebookPostIsAFigureForTheEmbedAroundItsLinkCard(string $url, string $postUrl): void
    {
        $html = $this->tag(self::CORE_TAGS . 'ezfacebook.html.twig', ['post_url' => $url]);

        self::assertMatchesRegularExpression('#^\s*<figure class="rt-fb-post" data-helse="facebook-post" data-post-url="' . preg_quote($postUrl, '#') . '" data-width="500" data-title="richtext\.postTitle" style="--rt-fb-width: 500px"><p class="rt-link-card-wrap">.*</figure>\s*$#s', $html);
        self::assertStringNotContainsString('<script', $html);
        self::assertStringNotContainsString('<iframe', $html);
    }

    public function testAFacebookPostWidthStaysWithinFacebooksLimits(): void
    {
        $tag = fn (array $params): string => $this->tag(self::CORE_TAGS . 'ezfacebook.html.twig', ['post_url' => 'https://www.facebook.com/a/posts/1'] + $params);

        self::assertStringContainsString('data-width="600" data-title="richtext.postTitle" style="--rt-fb-width: 600px"', $tag(['width' => '600']));
        self::assertStringContainsString('--rt-fb-width: 750px', $tag(['width' => 2000]));
        self::assertStringContainsString('--rt-fb-width: 350px', $tag(['width' => 10]));
        self::assertStringContainsString('--rt-fb-width: 500px', $tag(['width' => '100%']));
    }

    public function testAFacebookUrlWithoutAPostIsOnlyTheLinkCard(): void
    {
        foreach (['https://www.facebook.com/ibexa.co', 'https://www.facebook.com/permalink.php', 'https://example.com/a/posts/1', 'https://notfacebook.com/a/posts/1'] as $url) {
            $html = $this->tag(self::CORE_TAGS . 'ezfacebook.html.twig', ['post_url' => $url]);

            self::assertStringNotContainsString('rt-fb-post', $html, $url);
            self::assertStringContainsString('class="rt-link-card"', $html, $url);
        }
    }

    public function testQualifioRendersTheCampaignThroughTheConnector(): void
    {
        $calls = [];
        $html = $this->tag(self::TAGS . 'qualifio.html.twig', ['campaign' => '123', 'width' => '100%', 'height' => '500'], null, [], [
            'render' => static function (array $controller) use (&$calls): string {
                $calls[] = $controller;

                return '<iframe-from-connector>';
            },
        ]);

        self::assertStringContainsString('<iframe-from-connector>', $html);
        self::assertSame('Ibexa\Bundle\ConnectorQualifio\Controller\QualifioController::embedCampaign', $calls[0]['controller']);
        self::assertSame(['campaign' => '123', 'width' => '100%', 'height' => '500'], $calls[0]['params']['params']);
    }

    public function testQualifioWithoutACampaignShowsThePlaceholder(): void
    {
        $html = $this->tag(self::TAGS . 'qualifio.html.twig', ['campaign' => '']);

        self::assertStringContainsString('class="rt-placeholder"', $html);
        self::assertStringContainsString('richtext.campaignUnavailable', $html);
    }

    public function testQualifioCampaignFrameIsTheConnectorUrl(): void
    {
        $html = $this->render('@ibexadesign/embed/qualifio/default.html.twig', ['campaign' => '123', 'url' => 'https://helse.qualifio.com/c/123', 'height' => '500']);

        self::assertStringContainsString('src="https://helse.qualifio.com/c/123"', $html);
        self::assertStringContainsString('title="richtext.campaignTitle"', $html);
        self::assertStringContainsString('height: 500px', $html);
    }

    public function testQualifioCampaignFrameWithoutAUrlShowsThePlaceholder(): void
    {
        // The connector leaves `url` out when it is not configured or the campaign does not exist.
        $html = $this->render('@ibexadesign/embed/qualifio/default.html.twig', ['campaign' => '123']);

        self::assertStringNotContainsString('<iframe', $html);
        self::assertStringContainsString('richtext.campaignUnavailable', $html);
    }

    public function testRowIsAFlexRowWithItsId(): void
    {
        $html = $this->tag(self::TAGS . 'row.html.twig', ['id' => 'team'], '<div>a</div><div>b</div>');

        self::assertStringContainsString('<div class="rt-row" id="team"><div>a</div><div>b</div></div>', $html);
        self::assertStringNotContainsString('id=', $this->tag(self::TAGS . 'row.html.twig', [], '<div>a</div>'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function cardBackgrounds(): iterable
    {
        foreach (['gray' => 'muted', 'sand' => 'muted', 'rose_light' => 'highlight', 'rose' => 'highlight', 'purple_light' => 'highlight',
            'purple' => 'highlight', 'green' => 'success', 'turquoise' => 'success', 'blue' => 'brand'] as $choice => $tone) {
            yield $choice => [$choice, $tone];
        }
    }

    /**
     * @dataProvider cardBackgrounds
     */
    public function testCardCollapsesItsBackgroundOntoATone(string $background, string $tone): void
    {
        $html = $this->tag(self::TAGS . 'card.html.twig', [
            'name' => 'Heart health', 'button_text' => 'Read more', 'button_link' => '/heart', 'icon' => 'fa-heart', 'background' => $background,
        ], '<p>Five habits.</p>');

        self::assertStringContainsString('class="rt-card rt-card--' . $tone . '"', $html);
        self::assertStringContainsString('<h3 class="rt-card__title">Heart health</h3>', $html);
        self::assertStringContainsString('<div class="rt-card__body"><p>Five habits.</p></div>', $html);
        self::assertStringContainsString('<a class="rt-card__cta" href="/heart">Read more', $html);
    }

    public function testCardLeavesOutWhatIsMissingAndNeverLinksAScript(): void
    {
        $html = $this->tag(self::TAGS . 'card.html.twig', ['name' => 'Heart', 'button_text' => 'Go', 'button_link' => 'javascript:alert(1)', 'background' => 'unknown']);

        self::assertStringContainsString('rt-card--muted', $html);
        self::assertStringNotContainsString('rt-card__body', $html);
        self::assertStringNotContainsString('<a', $html);
        self::assertStringNotContainsStringIgnoringCase('javascript', $html);
    }

    /**
     * Review Focus 1: a tag with nothing to show prints no empty wrapper.
     *
     * @return iterable<string, array{string, array<string, string>, ?string}>
     */
    public static function emptyTags(): iterable
    {
        yield 'card without title, text or usable button' => [self::TAGS . 'card.html.twig', ['button_text' => 'Go', 'button_link' => 'javascript:alert(1)', 'background' => 'blue'], null];
        yield 'card with a link but no label' => [self::TAGS . 'card.html.twig', ['button_link' => '/heart'], null];
        yield 'factbox without title or text' => [self::PROTOTYPE_TAGS . 'factbox.html.twig', ['title' => ' '], null];
        yield 'call to action without text' => [self::PROTOTYPE_TAGS . 'call_to_action.html.twig', ['style' => 'primary'], '<p> </p>'];
        yield 'call to action without content' => [self::PROTOTYPE_TAGS . 'call_to_action.html.twig', [], null];
        yield 'row without content' => [self::TAGS . 'row.html.twig', ['id' => 'team'], null];
        yield 'row with blank content' => [self::TAGS . 'row.html.twig', [], "  \n "];
    }

    /**
     * @param array<string, string> $params
     *
     * @dataProvider emptyTags
     */
    public function testATagWithNothingToShowRendersNothing(string $template, array $params, ?string $content): void
    {
        self::assertSame('', trim($this->tag($template, $params, $content)));
    }

    public function testFactboxIsAnAsideWithItsTitle(): void
    {
        $html = $this->tag(self::PROTOTYPE_TAGS . 'factbox.html.twig', ['title' => 'Did you know?'], '<p>Fact.</p>');

        self::assertStringContainsString('<aside class="rt-factbox">', $html);
        self::assertStringContainsString('<p class="rt-factbox__title">Did you know?</p>', $html);
        self::assertStringContainsString('<p>Fact.</p>', $html);
        self::assertStringNotContainsString('rt-factbox__title', $this->tag(self::PROTOTYPE_TAGS . 'factbox.html.twig', [], '<p>Fact.</p>'));
    }

    /**
     * @return iterable<string, array{?string, string}>
     */
    public static function callToActionStyles(): iterable
    {
        yield 'primary' => ['primary', 'btn--primary'];
        yield 'secondary' => ['secondary', 'btn--secondary'];
        yield 'unknown' => ['tertiary', 'btn--primary'];
        yield 'none' => [null, 'btn--primary'];
    }

    /**
     * @dataProvider callToActionStyles
     */
    public function testCallToActionTurnsTheInnerLinkIntoAButton(?string $style, string $modifier): void
    {
        $html = $this->tag(self::PROTOTYPE_TAGS . 'call_to_action.html.twig', null === $style ? [] : ['style' => $style], '<p><a href="/book" title="Book">Book a visit</a></p>');

        self::assertStringContainsString('<div class="rt-cta">', $html);
        self::assertStringContainsString('<a class="btn ' . $modifier . ' btn--md" href="/book" title="Book">Book a visit</a>', $html);
        self::assertStringNotContainsString('<p>', $html);
    }

    public function testCallToActionWithoutALinkKeepsItsText(): void
    {
        $html = $this->tag(self::PROTOTYPE_TAGS . 'call_to_action.html.twig', ['style' => 'primary'], '<p>Call us</p>');

        self::assertStringContainsString('<span class="btn btn--primary btn--md">Call us</span>', $html);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function customStyles(): iterable
    {
        for ($level = 1; $level <= 6; ++$level) {
            yield 'heading ' . $level => ['text_heading_inline_' . $level, 'rt-heading rt-heading--' . $level];
        }
        yield 'lead large' => ['text_body_lead_large', 'prose-lead prose-lead--large'];
        yield 'lead medium' => ['text_body_lead_medium', 'prose-lead prose-lead--medium'];
        yield 'button dark' => ['button_dark', 'btn btn--md rt-button rt-button--dark'];
        yield 'button gray' => ['button_gray', 'btn btn--md rt-button rt-button--gray'];
    }

    /**
     * @dataProvider customStyles
     */
    public function testCustomStylesWrapTheirContent(string $template, string $class): void
    {
        $html = $this->tag(self::STYLES . $template . '.html.twig', [], 'Hello <strong>world</strong>');

        self::assertSame('<span class="' . $class . '">Hello <strong>world</strong></span>', trim($html));
    }

    /**
     * @dataProvider customStyles
     */
    public function testBlockCustomStylesUseADivWithTheirId(string $template, string $class): void
    {
        $html = $this->tag(self::STYLES . $template . '.html.twig', [], '<p>Hello</p>', ['is_inline' => false, 'id' => 'intro']);

        self::assertSame('<div class="' . $class . '" id="intro"><p>Hello</p></div>', trim($html));
    }

    public function testACustomStyleWithoutContentRendersNothing(): void
    {
        self::assertSame('', trim($this->tag(self::STYLES . 'text_heading_inline_2.html.twig', [], null)));
    }
}
