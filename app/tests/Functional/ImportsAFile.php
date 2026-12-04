<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\DomCrawler\Field\FileFormField;

/**
 * Alice sends an OPML file from "Subscriptions", through the form of a browser without JavaScript.
 *
 * @require-extends WebTestCase
 */
trait ImportsAFile
{
    use SubscribesThroughTheForm;

    private function importFixture(string $name): Crawler
    {
        return $this->importFile(\dirname(__DIR__) . "/Fixtures/opml/{$name}");
    }

    private function importOpml(string $outlines): Crawler
    {
        $path = tempnam(sys_get_temp_dir(), prefix: 'opml');
        static::assertIsString($path);
        file_put_contents(
            $path,
            "<?xml version=\"1.0\" encoding=\"UTF-8\"?><opml version=\"2.0\"><body>{$outlines}</body></opml>",
        );

        try {
            return $this->importFile($path);
        } finally {
            unlink($path);
        }
    }

    private function importFile(string $path): Crawler
    {
        $form = $this->client->request('GET', uri: '/subscriptions')->selectButton('Import')->form();
        $field = $form['file'];
        static::assertInstanceOf(FileFormField::class, $field);
        $field->upload($path);
        $this->client->submit($form);

        if ($this->client->getResponse()->isRedirection()) {
            $this->client->followRedirect();
        }

        return $this->client->getCrawler();
    }

    /**
     * @param array<string, string> $choices the choice of each line, by the address of its feed
     */
    private function startImport(array $choices = []): void
    {
        $form = $this->client->getCrawler()->selectButton('Import these feeds')->form();
        foreach ($this->client->getCrawler()->filter('[data-test="import-line"]') as $line) {
            $address = new Crawler($line)
                ->filter('p')
                ->eq(1)
                ->text();
            if (\array_key_exists($address, $choices)) {
                $name = (string) new Crawler($line)
                    ->filter('input[type="radio"]')
                    ->attr('name');
                $field = $form[$name];
                static::assertInstanceOf(ChoiceFormField::class, $field);
                $field->select($choices[$address]);
            }
        }

        $this->client->submit($form);
    }
}
