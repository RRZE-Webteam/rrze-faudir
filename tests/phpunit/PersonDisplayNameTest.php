<?php

declare(strict_types=1);

use RRZE\FAUdir\Person;

/** Check automatic suffix punctuation independently of the surrounding person template. */
final class PersonDisplayNameTest extends WP_UnitTestCase {
    /** Plain text, full HTML and selected fields must agree on the separator. */
    public function testAutomaticSuffixPunctuation(): void {
        foreach ([
            'LL.M. (Cambridge)' => 'Tim Sprenger, LL.M. (Cambridge)',
            'PhD' => 'Tim Sprenger (PhD)',
            '' => 'Tim Sprenger',
            '   ' => 'Tim Sprenger',
        ] as $suffix => $expected) {
            $person = new Person(['givenName' => 'Tim', 'familyName' => 'Sprenger', 'honorificSuffix' => $suffix]);
            $fields = ['givenName', 'familyName', 'honorificSuffix'];
            self::assertSame($expected, $person->getDisplayNameText());
            self::assertSame($expected, wp_strip_all_tags($person->getDisplayName()));
            self::assertSame($expected, wp_strip_all_tags($person->getRenderedDisplayName($fields)));
        }
    }

    /** A missing or hidden name part must not leave a stray space or comma. */
    public function testSeparatorDependsOnVisibleNameParts(): void {
        $person = new Person(['givenName' => 'Tim', 'honorificSuffix' => 'LL.M. (Cambridge)']);
        self::assertSame('Tim, LL.M. (Cambridge)', wp_strip_all_tags($person->getDisplayName()));
        self::assertSame('LL.M. (Cambridge)', wp_strip_all_tags($person->getRenderedDisplayName(['honorificSuffix'])));
        self::assertSame('Tim', wp_strip_all_tags($person->getRenderedDisplayName(['givenName'])));
    }

    /** Only the composite placeholder supplies punctuation. Individual values remain escaped once. */
    public function testExplicitSuffixFormatKeepsItsOwnSeparator(): void {
        $person = new Person(['familyName' => 'Sprenger', 'honorificSuffix' => 'LL.M. (A & B)']);
        $automatic = $person->getRenderedDisplayName(['displayname'], false, '#displayname#');
        $custom = $person->getRenderedDisplayName(['displayname'], false, '#familyName# – #honorificSuffix#');
        self::assertSame('Sprenger, LL.M. (A &amp; B)', wp_strip_all_tags($automatic));
        self::assertSame('Sprenger – LL.M. (A &amp; B)', wp_strip_all_tags($custom));
        self::assertStringContainsString('itemprop="honorificSuffix">LL.M. (A &amp; B)</span>', $person->getDisplayName());
    }
}
