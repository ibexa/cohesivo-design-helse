<?php

// Ibexa's rule set stamps the proprietary Ibexa header ("All rights reserved"); this package is MIT, so the
// header_comment rule is overridden with the MIT header every file in src/ and tests/ already carries.
return (new Ibexa\CodeStyle\PhpCsFixer\InternalConfigFactory())
    ->withRules([
        'header_comment' => [
            'comment_type' => 'PHPDoc',
            'header' => "@copyright Copyright (C) Ibexa AS\n@license MIT, see LICENSE",
            'location' => 'after_open',
            'separate' => 'top',
        ],
    ])
    ->buildConfig()
    ->setFinder(
        PhpCsFixer\Finder::create()
            ->in([__DIR__ . '/src', __DIR__ . '/tests'])
            ->files()->name('*.php')
    )
;
