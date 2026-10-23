<?php

/**
 * @copyright Copyright (C) Ibexa AS
 * @license MIT, see LICENSE
 */
declare(strict_types=1);

namespace Ibexa\DesignHelse\Command;

use Twig\Node\EmptyNode;
use Twig\Node\Node;
use Twig\Token;
use Twig\TokenParser\AbstractTokenParser;

/**
 * Swallows a tag the translation check's private Twig environment does not know (`{% ibexa_unknown_tag %}`, and
 * the `end…` of a block tag), so the keys in the rest of the template are still extracted.
 */
final class IgnoredTagTokenParser extends AbstractTokenParser
{
    public function __construct(private readonly string $tag)
    {
    }

    public function parse(Token $token): Node
    {
        $stream = $this->parser->getStream();
        while (!$stream->test(Token::BLOCK_END_TYPE)) {
            $stream->next();
        }
        $stream->next();

        return new EmptyNode($token->getLine());
    }

    public function getTag(): string
    {
        return $this->tag;
    }
}
