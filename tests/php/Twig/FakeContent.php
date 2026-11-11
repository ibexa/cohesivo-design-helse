<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\Tests\DesignHelse\Twig;

/**
 * Content double for template tests: the subset of Cohesivo's Content that Helse templates read, with no repository.
 *
 * Each field carries what the {@see TemplateTestCase} stubs return for it: `html` for `ibexa_render_field`, `value`
 * for `ibexa_field_value`, and `empty` (default: `value` is empty) for `ibexa_field_is_empty`. A field that is not
 * declared does not exist, so `ibexa_has_field` is false for it.
 *
 * Usage:
 *     FakeContent::create('article', ['title' => ['value' => 'Cardio care'], 'image' => ['type' => 'ibexa_image']],
 *         ['name' => 'Cardio care', 'locationId' => 42])
 */
final class FakeContent
{
    /**
     * @param array<string, object> $fieldsByLanguage identifier => field (fieldDefIdentifier, fieldTypeIdentifier,
     *     value, html, empty, and languageCode when given)
     */
    private function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly object $contentInfo,
        public readonly object $contentType,
        public readonly object $versionInfo,
        public readonly array $fieldsByLanguage,
    ) {
    }

    /**
     * @param array<string, array{type?: string, value?: mixed, html?: ?string, empty?: bool, languageCode?: string}> $fields
     *     `languageCode`: the field's language; a field without one has no languageCode property
     * @param array{name?: string, id?: int, locationId?: ?int, publishedDate?: \DateTimeInterface, typeName?: string, fieldSettings?: array<string, array<string, mixed>>} $opts
     *     `fieldSettings`: identifier => field settings of the content type's field definition (selection options)
     */
    public static function create(string $type, array $fields, array $opts = []): self
    {
        $id = $opts['id'] ?? 1;
        $name = $opts['name'] ?? '';
        $contentInfo = (object)[
            'id' => $id,
            'name' => $name,
            'mainLocationId' => $opts['locationId'] ?? null,
            'publishedDate' => $opts['publishedDate'] ?? new \DateTimeImmutable('2026-01-15T09:00:00+00:00'),
        ];

        $byIdentifier = [];
        foreach ($fields as $identifier => $field) {
            $value = $field['value'] ?? null;
            $byIdentifier[$identifier] = (object)([
                'fieldDefIdentifier' => $identifier,
                'fieldTypeIdentifier' => $field['type'] ?? 'ibexa_string',
                'value' => $value,
                'html' => $field['html'] ?? null,
                'empty' => $field['empty'] ?? ($value === null || $value === '' || $value === []),
            ] + (isset($field['languageCode']) ? ['languageCode' => $field['languageCode']] : []));
        }

        return new self(
            $id,
            $name,
            $contentInfo,
            new class($type, $opts['typeName'] ?? ucfirst(str_replace('_', ' ', $type)), $opts['fieldSettings'] ?? []) {
                /** @param array<string, array<string, mixed>> $fieldSettings */
                public function __construct(public readonly string $identifier, public readonly string $name, private readonly array $fieldSettings)
                {
                }

                public function getFieldDefinition(string $identifier): ?object
                {
                    return isset($this->fieldSettings[$identifier]) ? (object)['fieldSettings' => $this->fieldSettings[$identifier]] : null;
                }
            },
            (object)['contentInfo' => $contentInfo],
            $byIdentifier,
        );
    }

    public function getField(string $identifier): ?object
    {
        return $this->fieldsByLanguage[$identifier] ?? null;
    }

    public function getFieldValue(string $identifier): mixed
    {
        return $this->getField($identifier)?->value;
    }
}
