<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\CrowdfundingBundle\Tests\Management;

use c975L\CrowdfundingBundle\Management\ProcedureProvider;
use PHPUnit\Framework\TestCase;

class ProcedureProviderTest extends TestCase
{
    private const array LOCALES = ['fr', 'en', 'es', 'it', 'no', 'pt', 'sv', 'nl', 'de', 'fi', 'da', 'pl', 'el', 'cs', 'hu', 'ro', 'sk', 'bg', 'hr', 'sl', 'et', 'lv', 'lt', 'is'];

    // Reads the bundle's own config/procedures.json and turns each row into a slug + title + body entry
    public function testGetProceduresReturnsOneEntryPerJsonRow(): void
    {
        $rawEntries = $this->rawEntries();

        $entries = new ProcedureProvider()->getProcedures();

        $this->assertCount(\count($rawEntries), $entries);
        $this->assertSame($rawEntries[0]['slug'], $entries[0]['slug']);
        $this->assertNotSame('', $entries[0]['title']);
        $this->assertNotSame('', $entries[0]['body']);
    }

    // Every procedure is written in every language the back-office is read in, a missing one falling back to English and reading as an oversight
    public function testEveryProcedureIsTranslatedInEveryLocale(): void
    {
        foreach ($this->rawEntries() as $entry) {
            foreach (self::LOCALES as $locale) {
                $this->assertArrayHasKey($locale, $entry['title'], $entry['slug']);
                $this->assertArrayHasKey($locale, $entry['body'], $entry['slug']);
            }
        }
    }

    // The one thing the procedure exists to say: a draw is written and mailed on the click, so the recording has to be running before it - a body losing that sentence would be a page of tool names
    public function testTheDrawProcedureWarnsThatThereIsNoSecondTake(): void
    {
        $entry = $this->rawEntries()[0];

        $this->assertSame('filmer-tirage-loterie', $entry['slug']);
        $this->assertStringContainsString('avant', $entry['body']['fr']);
        $this->assertStringContainsString('seconde prise', $entry['body']['fr']);
    }

    // The one thing this procedure exists to say: a news is written in one place and corrected in another, so neither screen is looked for where it is not
    public function testTheNewsProcedureSaysWhereANewsIsWrittenAndWhereItIsCorrected(): void
    {
        $entry = $this->rawEntries()[1];

        $this->assertSame('publier-actualite-campagne', $entry['slug']);
        $this->assertStringContainsString('page publique', $entry['body']['fr']);
        $this->assertStringContainsString('Nouvelles', $entry['body']['fr']);
    }

    // A procedure sends its reader to the menu entry and the section by name, so both are the ones the screen shows
    public function testEveryProcedureNamesTheScreenAsTheCatalogDoes(): void
    {
        $sections = ['filmer-tirage-loterie' => 'label.lottery', 'publier-actualite-campagne' => 'label.news'];

        foreach (self::LOCALES as $locale) {
            $catalog = $this->catalog($locale);

            foreach ($this->rawEntries() as $entry) {
                $this->assertStringContainsString(' → ' . $catalog['label.crowdfundings'] . '**', $entry['body'][$locale], $entry['slug'] . ' ' . $locale);
                $this->assertStringContainsString('**' . $catalog[$sections[$entry['slug']]] . '**', $entry['body'][$locale], $entry['slug'] . ' ' . $locale);
            }
        }
    }

    // The last step of two guided projects names the procedure to read next, under the title it is listed with
    public function testTheGuidedStepsQuoteTheProceduresByTheirTitle(): void
    {
        $steps = ['filmer-tirage-loterie' => 'lottery_done', 'publier-actualite-campagne' => 'news_done'];

        foreach (self::LOCALES as $locale) {
            $catalog = $this->catalog($locale);

            foreach ($this->rawEntries() as $entry) {
                $this->assertStringContainsString($entry['title'][$locale], $catalog['description.guided_step_crowdfunding_' . $steps[$entry['slug']]], $entry['slug'] . ' ' . $locale);
            }
        }
    }

    // The catalog of one locale, source => target
    private function catalog(string $locale): array
    {
        $xliff = simplexml_load_file(\dirname(__DIR__, 2) . '/translations/crowdfunding.' . $locale . '.xlf');
        $this->assertNotFalse($xliff);

        $catalog = [];
        foreach ($xliff->file->body->{'trans-unit'} as $unit) {
            $catalog[(string) $unit->source] = (string) $unit->target;
        }

        return $catalog;
    }

    private function rawEntries(): array
    {
        return json_decode((string) file_get_contents(\dirname(__DIR__, 2) . '/config/procedures.json'), true);
    }
}
