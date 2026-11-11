<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Templates;

use Ibexa\Tests\DesignHelse\Twig\FakeContent;
use Ibexa\Tests\DesignHelse\Twig\TemplateTestCase;
use Symfony\Bridge\Twig\Extension\FormExtension;
use Symfony\Bridge\Twig\Form\TwigRendererEngine;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormRenderer;
use Symfony\Component\Form\Forms;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Validation;
use Twig\Environment;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;

/**
 * Form Builder forms: the `ibexa_form_field` block with the Helse form theme, rendered from a real Symfony form the
 * way Form Builder builds one (a named root holding a `fields` group), the captcha widget, the full and embed views
 * and the submit message and redirect pages.
 *
 * The form posts natively, so a submission with errors is re-rendered by the server: those tests submit the form
 * and render it again, which is what the page shows when JavaScript is off.
 */
final class FormTest extends TemplateTestCase
{
    private const FIELD_HARNESS = '{% use "@ibexadesign/fields/ibexa_form_field.html.twig" %}{{ block("ibexa_form_field") }}';
    private const CAPTCHA_HARNESS = '{% use "@ibexadesign/fields/captcha.html.twig" %}{% form_theme form "@ibexadesign/form/form_theme.html.twig" %}{{ block("ajax_captcha_widget") }}';
    private const ROOT = 'form-eng-GB-411-2328';

    protected function configureTwig(Environment $twig): void
    {
        $loader = $twig->getLoader();
        self::assertInstanceOf(ChainLoader::class, $loader);
        $loader->addLoader(new FilesystemLoader(dirname(__DIR__, 3) . '/vendor/symfony/twig-bridge/Resources/views/Form'));

        $twig->addExtension(new FormExtension());
        $engine = new TwigRendererEngine(['form_div_layout.html.twig'], $twig);
        $twig->addRuntimeLoader(new FactoryRuntimeLoader([FormRenderer::class => static fn (): FormRenderer => new FormRenderer($engine)]));
    }

    /**
     * The shape Form Builder gives a form (Ibexa\FormBuilder\FieldType\FormFactory): a root named after the content
     * field and a `fields` group with one child per form field, labels not translated.
     */
    private static function contactForm(): FormInterface
    {
        $factory = Forms::createFormFactoryBuilder()
            ->addExtension(new ValidatorExtension(Validation::createValidator()))
            ->getFormFactory();

        $fields = $factory->createNamedBuilder('fields', FormType::class)
            ->add('name', TextType::class, ['label' => 'Name', 'required' => true, 'constraints' => [new NotBlank()], 'translation_domain' => false])
            ->add('email', EmailType::class, ['label' => 'Email', 'required' => false, 'translation_domain' => false, 'help' => 'We reply within a day.'])
            ->add('topic', ChoiceType::class, ['label' => 'Topic', 'required' => false, 'choices' => ['Booking' => 'booking', 'Billing' => 'billing'], 'translation_domain' => false, 'choice_translation_domain' => false])
            ->add('contact', ChoiceType::class, ['label' => 'Contact me by', 'expanded' => true, 'required' => true, 'choices' => ['Phone' => 'phone', 'Letter' => 'letter'], 'translation_domain' => false, 'choice_translation_domain' => false])
            ->add('message', TextareaType::class, ['label' => 'Message', 'required' => false, 'translation_domain' => false])
            ->add('consent', CheckboxType::class, ['label' => 'I agree', 'required' => true, 'translation_domain' => false])
            ->add('send', SubmitType::class, ['label' => 'Send', 'translation_domain' => false]);

        return $factory->createNamedBuilder(self::ROOT, FormType::class)->add($fields)->getForm();
    }

    private function renderForm(FormInterface $form): string
    {
        $content = FakeContent::create('form', ['form' => ['type' => 'ibexa_form', 'value' => new class($form) {
            public function __construct(private readonly FormInterface $form)
            {
            }

            public function getForm(): FormInterface
            {
                return $this->form;
            }
        }]], ['name' => 'Contact us']);

        return $this->render('harness.html.twig', [
            'field' => $content->getField('form'),
            'content' => $content,
            'parameters' => [],
        ], [], ['harness.html.twig' => self::FIELD_HARNESS]);
    }

    private static function id(string $child): string
    {
        return self::ROOT . '_fields_' . $child;
    }

    public function testTheFormPostsNativelyWithTheHelseHooksAndTheValidationMessages(): void
    {
        $html = $this->renderForm(self::contactForm());

        self::assertMatchesRegularExpression('#<form name="' . self::ROOT . '" method="post"[^>]* novalidate="novalidate"#', $html);
        self::assertSame(1, substr_count($html, 'data-helse="form"'), 'on the <form> only, not repeated on its inner wrapper');
        self::assertMatchesRegularExpression('#<form [^>]*class="helse-form"#', $html);
        self::assertMatchesRegularExpression('#<form [^>]*data-msg-required="form\.required"#', $html);
        self::assertMatchesRegularExpression('#<form [^>]*data-msg-email="form\.invalidEmail"#', $html);
        self::assertStringNotContainsString('role="alert"', $html);
        self::assertStringNotContainsString('aria-invalid', $html);
    }

    public function testLabelsMarkRequiredFieldsForSightedAndScreenReaderUsers(): void
    {
        $html = $this->renderForm(self::contactForm());

        self::assertMatchesRegularExpression(
            '#<label for="' . self::id('name') . '" class="helse-form__label">Name<span class="helse-form__required" aria-hidden="true">\*</span><span class="sr-only"> form\.required</span></label>#',
            $html,
        );
        self::assertMatchesRegularExpression('#<label for="' . self::id('email') . '" class="helse-form__label">Email</label>#', $html, 'optional: no marker');
        self::assertMatchesRegularExpression('#<input type="text" id="' . self::id('name') . '" name="' . self::ROOT . '\[fields\]\[name\]" required="required" class="helse-form__input"#', $html);
        self::assertMatchesRegularExpression('#<input type="email" id="' . self::id('email') . '"[^>]*class="helse-form__input"#', $html);
        self::assertMatchesRegularExpression('#<textarea id="' . self::id('message') . '"[^>]*class="helse-form__input helse-form__input--textarea"#', $html);
        self::assertSame(3, substr_count($html, 'class="sr-only"'), 'the name, the radio group and the checkbox');
    }

    public function testHelpIsLinkedToItsField(): void
    {
        $html = $this->renderForm(self::contactForm());

        self::assertStringContainsString('<p id="' . self::id('email') . '_help" class="helse-form__help">We reply within a day.</p>', $html);
        self::assertMatchesRegularExpression('#<input type="email" id="' . self::id('email') . '"[^>]*aria-describedby="' . self::id('email') . '_help"#', $html);
    }

    public function testTheSelectStartsWithTheTranslatedPlaceholder(): void
    {
        $html = $this->renderForm(self::contactForm());

        self::assertMatchesRegularExpression('#<select id="' . self::id('topic') . '" name="[^"]+" class="helse-form__input helse-form__input--select"><option value="" selected="selected">field\.select</option><option value="booking">Booking</option>#', $html);
    }

    public function testTheRadioGroupIsAFieldsetWithALegend(): void
    {
        $html = $this->renderForm(self::contactForm());

        self::assertMatchesRegularExpression('#<fieldset class="helse-form__field" data-helse="form-field"><legend class="helse-form__label">Contact me by<span class="helse-form__required" aria-hidden="true">\*</span>#', $html);
        self::assertMatchesRegularExpression('#<label class="helse-form__option" for="' . self::id('contact') . '_0"><input type="radio" id="' . self::id('contact') . '_0"[^>]*/><span>Phone</span></label>#', $html);
    }

    public function testTheCheckboxComesBeforeItsLabel(): void
    {
        $html = $this->renderForm(self::contactForm());

        self::assertMatchesRegularExpression('#<div class="helse-form__field helse-form__field--check" data-helse="form-field"><input type="checkbox" id="' . self::id('consent') . '"[^>]*class="helse-form__checkbox"[^>]*/><label for="' . self::id('consent') . '" class="helse-form__label">I agree<span class="helse-form__required"#', $html);
    }

    public function testTheSubmitButtonIsThePrimaryPill(): void
    {
        $html = $this->renderForm(self::contactForm());

        self::assertMatchesRegularExpression('#<div class="helse-form__actions"><button type="submit" id="' . self::id('send') . '" name="[^"]+" class="btn btn--primary helse-form__submit">Send</button></div>#', $html);
    }

    public function testAnEmptySubmissionRendersInlineErrorsLinkedToTheirFields(): void
    {
        $form = self::contactForm();
        $form->submit([]);
        $html = $this->renderForm($form);

        $error = self::id('name') . '_error1';
        self::assertMatchesRegularExpression('#<div class="helse-form__field helse-form__field--invalid" data-helse="form-field">#', $html);
        self::assertMatchesRegularExpression('#<input type="text" id="' . self::id('name') . '"[^>]*aria-describedby="' . $error . '"[^>]*aria-invalid="true"#', $html);
        self::assertStringContainsString('<p id="' . $error . '" class="helse-form__error" role="alert">This value should not be blank.</p>', $html);
        self::assertMatchesRegularExpression('#<input type="email" id="' . self::id('email') . '"(?![^>]*aria-invalid)[^>]*>#', $html, 'a valid field is not marked');
    }

    public function testAFieldWithAnErrorHidesItsHelpAndPointsAtTheError(): void
    {
        $factory = Forms::createFormFactoryBuilder()->addExtension(new ValidatorExtension(Validation::createValidator()))->getFormFactory();
        $form = $factory->createNamedBuilder(self::ROOT, FormType::class)
            ->add($factory->createNamedBuilder('fields', FormType::class)
                ->add('email', EmailType::class, ['label' => 'Email', 'help' => 'Work address', 'constraints' => [new NotBlank()], 'translation_domain' => false]))
            ->getForm();
        $form->submit([]);
        $html = $this->renderForm($form);

        self::assertStringContainsString('<p id="' . self::id('email') . '_help" class="helse-form__help" hidden>Work address</p>', $html);
        self::assertMatchesRegularExpression('#aria-describedby="' . self::id('email') . '_error1"#', $html);
    }

    public function testAFailedSubmissionKeepsTheEnteredValues(): void
    {
        $form = self::contactForm();
        $form->submit(['fields' => ['name' => '', 'email' => 'jane@example.com', 'topic' => 'billing', 'contact' => 'letter', 'message' => "Hello\nthere", 'consent' => '1']]);
        $html = $this->renderForm($form);

        self::assertStringContainsString('role="alert"', $html);
        self::assertMatchesRegularExpression('#<input type="email" id="' . self::id('email') . '"[^>]*value="jane@example.com"#', $html);
        self::assertStringContainsString('<option value="billing" selected="selected">Billing</option>', $html);
        self::assertStringNotContainsString('<option value="" selected="selected">', $html);
        self::assertMatchesRegularExpression('#id="' . self::id('contact') . '_1"[^>]*checked="checked"#', $html);
        self::assertMatchesRegularExpression('#<textarea id="' . self::id('message') . "\"[^>]*>Hello\nthere</textarea>#", $html);
        self::assertMatchesRegularExpression('#id="' . self::id('consent') . '"[^>]*checked="checked"#', $html);
    }

    public function testAnErrorOfTheWholeFormIsShownAboveTheFields(): void
    {
        $form = self::contactForm();
        $form->submit(['fields' => ['name' => 'Jane'], 'unexpected' => 'x']);
        $html = $this->renderForm($form);

        self::assertMatchesRegularExpression('#<p id="' . self::ROOT . '_error1" class="helse-form__error helse-form__error--form" role="alert">[^<]+</p>#', $html);
    }

    public function testAnEmptyFormFieldRendersNothing(): void
    {
        $content = FakeContent::create('form', ['form' => ['type' => 'ibexa_form', 'value' => new class() {
            public function getForm(): ?FormInterface
            {
                return null;
            }
        }]]);
        $html = $this->render('harness.html.twig', ['field' => $content->getField('form'), 'content' => $content, 'parameters' => []], [], ['harness.html.twig' => self::FIELD_HARNESS]);

        self::assertSame('', trim($html));
    }

    public function testCaptchaKeepsFormBuildersAjaxContractWithAHelseReloadButton(): void
    {
        $factory = Forms::createFormFactoryBuilder()->getFormFactory();
        $view = $factory->createNamed('captcha', TextType::class, null, ['required' => true])->createView();
        $html = $this->render('harness.html.twig', [
            'form' => $view,
            'is_human' => false,
            'reload' => true,
            'field' => (object)['id' => '7'],
            'captcha_width' => 200,
            'captcha_height' => 50,
        ], [], ['harness.html.twig' => self::CAPTCHA_HARNESS]);

        self::assertMatchesRegularExpression('#<p class="captcha__fail-to-load helse-captcha__error" hidden>form\.captchaFailed</p>#', $html);
        self::assertMatchesRegularExpression('#<img class="captcha_image helse-captcha__image" src="data:," data-field-id="7" data-path="ibexa\.form_builder\.captcha\.get_url\?fieldId=7" alt="" width="200" height="50">#', $html);
        self::assertMatchesRegularExpression('#<button type="button" class="captcha_reload helse-captcha__reload">form\.captchaReload</button>#', $html);
        self::assertMatchesRegularExpression('#<input type="text" id="captcha" name="captcha" required="required" class="helse-form__input"#', $html);
        // Form Builder's captcha.js looks the error and the reload button up next to the image.
        self::assertSame(1, preg_match('#<div class="helse-captcha__challenge">(.*?)</div>#s', $html, $challenge));
        foreach (['captcha_image', 'captcha_reload', 'captcha__fail-to-load'] as $class) {
            self::assertStringContainsString($class, $challenge[1]);
        }
    }

    public function testCaptchaOfAVisitorAlreadyVerifiedShowsNoChallenge(): void
    {
        $view = Forms::createFormFactoryBuilder()->getFormFactory()->createNamed('captcha', TextType::class)->createView();
        $html = $this->render('harness.html.twig', ['form' => $view, 'is_human' => true], [], ['harness.html.twig' => self::CAPTCHA_HARNESS]);

        self::assertStringNotContainsString('<img', $html);
        self::assertStringNotContainsString('<input', $html);
    }

    private static function formContent(array $fields = []): FakeContent
    {
        return FakeContent::create('form', $fields + [
            'title' => ['value' => 'Contact us'],
            'form' => ['type' => 'ibexa_form', 'value' => (object)['id' => 1], 'html' => '<form class="helse-form">fields</form>'],
        ], ['name' => 'Contact us content', 'id' => 411]);
    }

    private static function rich(string $html): array
    {
        return ['type' => 'ibexa_richtext', 'value' => (object)['xml' => $html]];
    }

    public function testFullViewShowsTheHeaderTheFormCardAndTheDescriptionBelow(): void
    {
        $html = $this->render('@ibexadesign/full/form.html.twig', ['content' => self::formContent([
            'sub_title' => ['value' => 'We answer within a day'],
            'short_description' => self::rich('<p>Write to us.</p>'),
            'description' => self::rich('<p>Opening hours.</p>'),
        ]), 'location' => (object)['id' => 412]]);

        self::assertStringContainsString('<html', $html, 'inside the pagelayout');
        self::assertMatchesRegularExpression('#<span class="section-heading__eyebrow">form\.eyebrow</span>\s*<h1[^>]*>Contact us</h1>#', $html);
        self::assertMatchesRegularExpression('#<p class="form-view__subtitle">We answer within a day</p>#', $html);
        self::assertStringContainsString('<p>Write to us.</p>', $html);
        self::assertMatchesRegularExpression('#<div class="form-card">\s*<form class="helse-form">fields</form>\s*</div>#', $html);
        self::assertGreaterThan(strpos($html, 'form-card'), strpos($html, '<p>Opening hours.</p>'), 'the description is below the card');
    }

    public function testFullViewWithOnlyATitleHasNoEmptyWrappersAndSaysTheFormHasNoFields(): void
    {
        $content = FakeContent::create('form', ['title' => ['value' => 'Contact us'], 'form' => ['type' => 'ibexa_form', 'value' => null]], ['name' => 'Contact us']);
        $html = $this->render('@ibexadesign/full/form.html.twig', ['content' => $content, 'location' => (object)['id' => 412]]);

        self::assertStringContainsString('form.noFieldsConfigured', $html);
        self::assertStringNotContainsString('form-view__subtitle', $html);
        self::assertStringNotContainsString('prose', $html);
    }

    public function testFullViewFallsBackToTheContentName(): void
    {
        $content = FakeContent::create('form', [], ['name' => 'Apply to a job']);
        $html = $this->render('@ibexadesign/full/form.html.twig', ['content' => $content, 'location' => (object)['id' => 413]]);

        self::assertMatchesRegularExpression('#<h1[^>]*>Apply to a job</h1>#', $html);
        self::assertStringContainsString('form.noFieldsConfigured', $html);
    }

    public function testFullViewWithoutLayoutRendersTheContentBlockOnly(): void
    {
        $html = $this->render('@ibexadesign/full/form.html.twig', ['content' => self::formContent(), 'location' => (object)['id' => 412], 'no_layout' => true, 'view_base_layout' => 'frag.html.twig'], [], ['frag.html.twig' => '[{% block content %}{% endblock %}]']);

        self::assertStringStartsWith('[', trim($html));
        self::assertStringContainsString('form-card', $html);
    }

    public function testSubmitMessageIsAStatusPanelWithTheEditorsMessage(): void
    {
        $html = $this->render('@ibexadesign/form_builder/form_submit_message.html.twig', [
            'content' => self::formContent(),
            'location' => (object)['id' => 412],
            'submit_message' => "Thanks for your message.\r\nWe will get back to you <soon>.",
        ]);

        self::assertStringContainsString('<html', $html, 'inside the pagelayout');
        self::assertMatchesRegularExpression('#<div class="form-success" role="status">#', $html);
        self::assertMatchesRegularExpression('#<span class="form-success__circle" aria-hidden="true">\s*<svg[^>]*>\s*<path class="form-success__check" d="M5 13l4 4L19 7"#', $html);
        self::assertStringContainsString('<p class="form-success__heading">form.successHeading</p>', $html);
        self::assertStringContainsString('Thanks for your message.<br />', $html);
        self::assertStringContainsString('We will get back to you &lt;soon&gt;.', $html);
        self::assertMatchesRegularExpression('#<h1[^>]*>Contact us</h1>#', $html);
    }

    public function testSubmitMessageFallsBackToTheGenericThankYou(): void
    {
        $html = $this->render('@ibexadesign/form_builder/form_submit_message.html.twig', ['content' => self::formContent(), 'location' => (object)['id' => 412], 'submit_message' => '']);

        self::assertStringContainsString('form.successBody', $html);
    }

    public function testRedirectRefreshesToTheTargetAndOffersALink(): void
    {
        $html = $this->render('@ibexadesign/form_builder/form_submit_redirect.html.twig', ['content' => self::formContent(), 'location' => (object)['id' => 412], 'redirect_url' => '/en/thanks?a=1&b=2']);

        self::assertMatchesRegularExpression('#<head>.*<meta http-equiv="refresh" content="0;url=/en/thanks\?a=1&amp;b=2">.*</head>#s', $html);
        self::assertStringContainsString('<a href="/en/thanks?a=1&amp;b=2" data-helse="form-redirect">form.redirecting</a>', $html);
    }

    /**
     * How Cohesivo renders an embedded form (rich text embed: ibexa_content::embedAction with `layout: false`, which
     * Form Builder handles in that sub-request) and a full view rendered as a fragment: `no_layout` is true.
     *
     * @return array<string, array{array<string, mixed>}>
     */
    public static function fragmentContexts(): array
    {
        return [
            'rich text embed' => [['no_layout' => true, 'view_base_layout' => 'frag.html.twig', 'objectParameters' => []]],
            'full view without layout' => [['no_layout' => true, 'view_base_layout' => 'frag.html.twig']],
        ];
    }

    /**
     * @dataProvider fragmentContexts
     *
     * @param array<string, mixed> $context
     */
    public function testSubmitMessageInAFragmentIsThePanelAlone(array $context): void
    {
        $html = $this->render('@ibexadesign/form_builder/form_submit_message.html.twig', $context + [
            'content' => self::formContent(),
            'location' => (object)['id' => 412],
            'submit_message' => 'Thanks.',
        ], [], ['frag.html.twig' => '[{% block content %}{% endblock %}]']);

        self::assertStringStartsWith('[', trim($html));
        self::assertStringNotContainsString('<html', $html);
        self::assertStringNotContainsString('<h1', $html, 'the host page has its own heading');
        self::assertMatchesRegularExpression('#<div class="form-view__column not-prose">\s*<div class="form-success" role="status">#', $html);
        self::assertStringContainsString('Thanks.', $html);
    }

    /**
     * @dataProvider fragmentContexts
     *
     * @param array<string, mixed> $context
     */
    public function testRedirectInAFragmentIsTheLinkAloneWithNoRefresh(array $context): void
    {
        $html = $this->render('@ibexadesign/form_builder/form_submit_redirect.html.twig', $context + [
            'content' => self::formContent(),
            'location' => (object)['id' => 412],
            'redirect_url' => '/en/thanks',
        ], [], ['frag.html.twig' => '[{% block content %}{% endblock %}]']);

        self::assertStringStartsWith('[', trim($html));
        self::assertStringNotContainsString('<html', $html);
        self::assertStringNotContainsString('http-equiv', $html, 'a refresh outside <head> is not valid');
        self::assertStringContainsString('<a href="/en/thanks" data-helse="form-redirect">form.redirecting</a>', $html);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unsafeRedirects(): array
    {
        return [
            'javascript' => ['javascript:alert(1)'],
            'data' => ['data:text/html,<script>alert(1)</script>'],
            'tab-split scheme' => ["java\tscript:alert(1)"],
            'empty' => [''],
        ];
    }

    /**
     * @dataProvider unsafeRedirects
     */
    public function testAnUnsafeRedirectTargetGetsNoRefreshAndNoLink(string $url): void
    {
        $html = $this->render('@ibexadesign/form_builder/form_submit_redirect.html.twig', ['content' => self::formContent(), 'location' => (object)['id' => 412], 'redirect_url' => $url]);

        self::assertStringNotContainsString('http-equiv', $html);
        self::assertStringNotContainsString('form-redirect', $html);
        self::assertStringNotContainsString('script:', $html);
        self::assertStringContainsString('form.successBody', $html, 'the submission went through; say so');
    }
}
