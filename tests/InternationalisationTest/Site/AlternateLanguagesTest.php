<?php declare(strict_types=1);

namespace InternationalisationTest\Site;

use CommonTest\AbstractHttpControllerTestCase;

/**
 * The public pages of the sites grouped by language link their translations.
 */
class AlternateLanguagesTest extends AbstractHttpControllerTestCase
{
    protected array $siteIds = [];

    protected array $slugs = [];

    protected ?int $itemId = null;

    protected $previousGroups;

    public function setUp(): void
    {
        parent::setUp();
        $this->loginAsAdmin();

        $services = $this->getApplication()->getServiceManager();
        $api = $services->get('Omeka\ApiManager');
        $siteSettings = $services->get('Omeka\Settings\Site');
        $settings = $services->get('Omeka\Settings');

        $suffix = 'intl-hreflang-' . substr(md5((string) mt_rand()), 0, 8);
        foreach (['fr' => 'fr', 'en' => 'en_GB', 'de' => 'de'] as $key => $locale) {
            $slug = $suffix . '-' . $key;
            $site = $api->create('sites', [
                'o:slug' => $slug,
                'o:title' => 'Site ' . $key,
                'o:theme' => 'default',
                'o:is_public' => true,
            ])->getContent();
            $this->siteIds[$key] = $site->id();
            $this->slugs[$key] = $slug;
            $siteSettings->set('locale', $locale, $site->id());
        }

        // The site "de" is not in the group.
        $group = [$this->slugs['fr'], $this->slugs['en']];
        $this->previousGroups = $settings->get('internationalisation_site_groups');
        $settings->set('internationalisation_site_groups', [
            $this->slugs['fr'] => $group,
            $this->slugs['en'] => $group,
        ]);

        $this->itemId = $api->create('items', [
            'o:site' => array_map(fn ($id) => ['o:id' => $id], array_values($this->siteIds)),
        ])->getContent()->id();
    }

    public function tearDown(): void
    {
        $this->loginAsAdmin();
        $services = $this->getApplication()->getServiceManager();
        $api = $services->get('Omeka\ApiManager');
        if ($this->itemId) {
            $api->delete('items', $this->itemId);
        }
        foreach ($this->siteIds as $siteId) {
            $api->delete('sites', $siteId);
        }
        $services->get('Omeka\Settings')->set('internationalisation_site_groups', $this->previousGroups ?: []);
        parent::tearDown();
    }

    public function testItemLinksItsTranslations(): void
    {
        $this->dispatchUnauthenticated('/s/' . $this->slugs['fr'] . '/item/' . $this->itemId);
        $this->assertResponseStatusCode(200);
        $links = $this->hreflangLinks();
        $this->assertSame(['fr', 'en-GB'], array_keys($links));
        $this->assertStringEndsWith('/s/' . $this->slugs['fr'] . '/item/' . $this->itemId, $links['fr']);
        $this->assertStringEndsWith('/s/' . $this->slugs['en'] . '/item/' . $this->itemId, $links['en-GB']);
    }

    public function testListKeepsQuery(): void
    {
        $this->dispatchUnauthenticated('/s/' . $this->slugs['en'] . '/item?page=2&sort_by=title');
        $this->assertResponseStatusCode(200);
        $links = $this->hreflangLinks();
        $this->assertCount(2, $links);
        $this->assertStringEndsWith('/s/' . $this->slugs['fr'] . '/item?page=2&sort_by=title', $links['fr']);
    }

    public function testSiteWithoutGroupHasNoLinks(): void
    {
        $this->dispatchUnauthenticated('/s/' . $this->slugs['de'] . '/item/' . $this->itemId);
        $this->assertResponseStatusCode(200);
        $this->assertSame([], $this->hreflangLinks());
    }

    protected function hreflangLinks(): array
    {
        $dom = new \DOMDocument();
        @$dom->loadHTML($this->getResponse()->getContent());
        $links = [];
        foreach ($dom->getElementsByTagName('link') as $link) {
            if ($link->getAttribute('rel') === 'alternate' && $link->hasAttribute('hreflang')) {
                $links[$link->getAttribute('hreflang')] = $link->getAttribute('href');
            }
        }
        return $links;
    }
}
