<?php

use RRZE\FAUdir\Config;
use RRZE\FAUdir\Template;

/** Verify the individual workplace columns retained by older FAU themes. */
final class PersonTableRoomTest extends WP_UnitTestCase {
    /**
     * Render one profile and check the full text of its room and floor cells, including accessible labels.
     *
     * @dataProvider workplaceCases
     * @param array $workplaces Directory workplace records for the primary contact.
     * @param string[] $rooms Expected room values in display order.
     * @param string[] $floors Expected floor values in display order.
     */
    public function testWorkplacesAppearInTheirOwnColumns(array $workplaces, array $rooms, array $floors): void {
        /** Use an older FAU theme with one cell per workplace field. */
        $templateName = static fn (): string => 'FAU-Einrichtungen';
        add_filter('template', $templateName);
        $template = new Template(new Config(), dirname(__DIR__, 2) . '/templates/');
        $html = $template->render('person_table', [
            'persons' => [[
                'givenName' => 'Example',
                'familyName' => 'Person',
                'contacts' => [['workplaces' => $workplaces]],
            ]],
            'show_fields' => ['room', 'floor'],
            'role' => '',
            'url' => 'https://example.org/profile',
        ]);

        $document = new DOMDocument();
        self::assertTrue($document->loadHTML($html));
        $xpath = new DOMXPath($document);

        // The template identifies each column by its td class and labels the values for screen readers.
        foreach (['room' => $rooms, 'floor' => $floors] as $field => $values) {
            $cells = $xpath->query("//tbody/tr/td[@class='faudir-$field']");
            self::assertCount(1, $cells);
            $label = $field === 'room' ? __('Room', 'rrze-faudir') : __('Floor', 'rrze-faudir');
            $expected = '';
            foreach ($values as $value) {
                $expected .= $label . ': ' . $value;
            }
            self::assertSame($expected, trim($cells->item(0)->textContent), $field);
        }
    }

    /**
     * Supply single, multiple and partially populated workplaces as returned by the directory.
     *
     * @return array<string,array{array,string[],string[]}> Workplace records and expected values.
     */
    public static function workplaceCases(): array {
        return [
            'one workplace' => [[['room' => 'R42', 'floor' => '5']], ['R42'], ['5']],
            'room number zero' => [[['room' => '0', 'floor' => '5']], ['0'], ['5']],
            'two workplaces, including literal markup in a room label' => [
                [['room' => 'R42', 'floor' => '5'], ['room' => 'R<em>17</em>', 'floor' => '2']],
                ['R42', 'R<em>17</em>'],
                ['5', '2'],
            ],
            'floor only' => [[['floor' => '5']], [], ['5']],
        ];
    }
}
