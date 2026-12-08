<?php

namespace Tests\Feature;

use App\LocalizedUrl;
use App\SiteSeo;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Tests\TestCase;

class MarketingSiteTest extends TestCase
{
    public function test_root_stays_swedish_regardless_of_browser_language(): void
    {
        $response = $this->withHeaders(['Accept-Language' => 'da,en;q=0.9'])->get('/');

        $response->assertOk()
            ->assertSee('<html lang="sv">', false)
            ->assertSee('Tydliga foton', false)
            ->assertSee('Jobbet är klart.', false)
            ->assertSee('content="sv_SE"', false)
            ->assertSee('https://klartfoto.se/', false)
            ->assertDontSee('<link rel="canonical" href="https://klartfoto.test/', false)
            ->assertDontSee('property="og:url" content="https://klartfoto.test/', false);
    }

    public function test_swedish_terms_page_explains_trial_prices_and_manual_invoice_activation(): void
    {
        config(['klartfoto.provider_contact_email' => 'kontakt@klartfoto.se']);

        $html = $this->get('/villkor')->assertOk()->getContent();

        $this->assertStringContainsString('<html lang="sv">', $html);
        $this->assertStringContainsString('<title>Användarvillkor | Klartfoto</title>', $html);
        $this->assertStringContainsString('<link rel="canonical" href="https://klartfoto.se/villkor">', $html);
        $this->assertStringContainsString('Uppdaterad 17 oktober 2026 · Version 1.3.', $html);
        $this->assertStringNotContainsString('Feedbackpilot', $html);
        $this->assertStringContainsString('mailto:kontakt@klartfoto.se', $html);
        $this->assertStringContainsString('kostnadsfritt i 14 dagar', $html);
        $this->assertStringContainsString('390 kr per månad exklusive moms', $html);
        $this->assertStringContainsString('790 kr per månad exklusive moms', $html);
        $this->assertStringContainsString('Start 3 900 kr per år och Team 7 900 kr per år exklusive moms', $html);
        $this->assertStringContainsString('Den är inte en betalning och aktiverar inte planen.', $html);
        $this->assertStringContainsString('Vi aktiverar den betalda planen när betalningen har registrerats.', $html);
        $this->assertStringContainsString('Abonnemanget löper tills vidare utan bindningstid', $html);
        $this->assertStringContainsString('säga upp abonnemanget när som helst genom att mejla oss innan den pågående perioden löper ut', $html);
        $this->assertStringNotContainsString('förnyas inte automatiskt', $html);
        $this->assertStringNotContainsString('hreflang="en"', $html);
        $this->assertStringContainsString('hreflang="x-default" href="https://klartfoto.se/villkor"', $html);
    }

    public function test_every_marketing_footer_links_to_the_swedish_terms_page(): void
    {
        foreach (config('marketing.locales') as $locale => $_metadata) {
            $this->get(LocalizedUrl::route('home', $locale, false))
                ->assertOk()
                ->assertSee('href="'.LocalizedUrl::route('contact', $locale, false).'"', false)
                ->assertSee(trans('marketing.nav.contact', [], $locale), false)
                ->assertSee('href="/villkor" lang="sv"', false)
                ->assertSee(trans('marketing.nav.terms', [], $locale), false)
                ->assertDontSee('marketing.nav.terms', false);
        }
    }

    public function test_each_of_the_49_localized_pages_has_a_unique_language_title_and_self_canonical(): void
    {
        $pageKeys = ['home', 'cleaning', 'renovation', 'property', 'report', 'privacy', 'contact'];
        $titlesByPage = [];

        foreach (config('marketing.locales') as $locale => $localeMetadata) {
            foreach ($pageKeys as $pageKey) {
                $path = LocalizedUrl::route($pageKey, $locale, false);
                $html = $this->get($path)->assertOk()->getContent();
                $canonical = SiteSeo::canonical($path);
                $catalogKey = match ($pageKey) {
                    'cleaning', 'renovation', 'property' => "marketing.industries.{$pageKey}.title",
                    default => "marketing.{$pageKey}.title",
                };
                $title = str_replace(':brand', config('marketing.brand'), __($catalogKey, [], $locale));

                $this->assertStringContainsString('<html lang="'.$locale.'">', $html);
                $this->assertStringContainsString('<title>'.$title.'</title>', $html);
                $this->assertStringContainsString('<link rel="canonical" href="'.$canonical.'">', $html);
                $this->assertStringContainsString('property="og:locale" content="'.$localeMetadata['og'].'"', $html);
                $this->assertStringContainsString('"inLanguage":"'.$localeMetadata['schema'].'"', $html);

                foreach (config('marketing.locales') as $alternateLocale => $_alternateMetadata) {
                    $alternatePath = LocalizedUrl::route($pageKey, $alternateLocale, false);
                    $this->assertStringContainsString(
                        'hreflang="'.$alternateLocale.'" href="'.SiteSeo::canonical($alternatePath).'"',
                        $html,
                    );
                }

                $defaultPath = LocalizedUrl::route($pageKey, 'sv', false);
                $this->assertStringContainsString('hreflang="x-default" href="'.SiteSeo::canonical($defaultPath).'"', $html);
                $titlesByPage[$pageKey][] = $title;

                if ($locale !== 'pl') {
                    $this->assertStringNotContainsString('Dołącz do listy testowej', $html);
                    $this->assertStringNotContainsString('Nie znaleziono tej strony', $html);
                    $this->assertStringNotContainsString(':brand', $html);
                }

                $this->assertStringNotContainsString('<div class="announcement"', $html);

                if (in_array($locale, config('marketing.indexable_locales'), true)) {
                    if ($pageKey === 'privacy') {
                        $this->assertStringContainsString('name="robots" content="noindex,nofollow"', $html);
                    }
                } else {
                    $this->assertStringContainsString('name="robots" content="noindex,follow"', $html);
                }
            }
        }

        foreach ($titlesByPage as $pageKey => $titles) {
            $this->assertCount(count(config('marketing.locales')), array_unique($titles), "Localized titles must be unique for {$pageKey}.");
        }
    }

    public function test_public_copy_uses_contact_language_without_prelaunch_promises(): void
    {
        $forbiddenByLocale = [
            'sv' => ['tidigt intresse', 'produkt under utveckling', 'testperiod', 'förbereds för serviceföretag', 'startdatum eller pris', 'konfiguration'],
            'en' => ['early access', 'early-access', 'in preparation', 'testing period', 'testing', 'project launch', 'launch date or price', 'not a finished system', 'configuration'],
            'pl' => ['wczesny dostęp', 'wczesnego dostępu', 'lista testowa', 'listy testowej', 'testów', 'w przygotowaniu', 'przed testami', 'okres testów', 'startu ani ceny', 'konfigurac'],
            'de' => ['frühzugang', 'testphase', 'zum test eingeladen', 'wird vorbereitet', 'tests', 'konfiguriert'],
            'nb' => ['tidlig tilgang', 'testperioden', 'testing', 'testlisten', 'under forberedelse', 'oppstartsdato eller pris', 'konfigurert'],
            'da' => ['tidlig adgang', 'testperioden', 'testlisten', 'under forberedelse', 'samtaler og test', 'konfigureret'],
            'fi' => ['ennakkokiinnostus', 'testijakso', 'testaamaan', 'testauksen', 'valmisteilla', 'kiinnostuslista', 'ennen testien'],
        ];

        foreach ($forbiddenByLocale as $locale => $phrases) {
            $catalog = json_encode(trans('marketing', [], $locale), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $this->assertIsString($catalog);
            $copy = mb_strtolower($catalog);

            foreach ($phrases as $phrase) {
                $this->assertStringNotContainsString(mb_strtolower($phrase), $copy, "Unexpected prelaunch copy for {$locale}: {$phrase}");
            }
        }
    }

    public function test_contact_submission_paths_are_localized_and_old_prelaunch_paths_are_not_public_routes(): void
    {
        $expectedPaths = [
            'sv' => '/kontakt',
            'en' => '/en/contact',
            'pl' => '/pl/kontakt',
            'de' => '/de/kontakt',
            'nb' => '/nb/kontakt',
            'da' => '/da/kontakt',
            'fi' => '/fi/yhteys',
        ];

        foreach ($expectedPaths as $locale => $path) {
            $this->assertSame($path, LocalizedUrl::route('signup', $locale, false));
            $this->assertSame($path, LocalizedUrl::route('contact', $locale, false));
            $this->assertSame(
                $path.'/'.config("marketing.contact_message_slugs.{$locale}"),
                LocalizedUrl::route('contact.message', $locale, false),
            );

            $this->get($path)->assertOk()
                ->assertSee('action="'.LocalizedUrl::route('contact.message', $locale, false).'"', false)
                ->assertSee('href="'.LocalizedUrl::route('privacy', $locale, false).'"', false)
                ->assertSee(trans('marketing.contact.submit', [], $locale), false)
                ->assertDontSee('marketing.contact.', false);
        }

        foreach ([
            '/intresse', '/en/early-access', '/pl/lista-testowa', '/de/fruehzugang',
            '/nb/tidlig-tilgang', '/da/tidlig-adgang', '/fi/ennakkokaytto',
        ] as $oldPath) {
            $this->post($oldPath)->assertStatus(405);
        }

        $this->get('/lista-testowa')->assertNotFound();
    }

    public function test_homepage_cta_links_to_contact_and_the_sample_report(): void
    {
        config([
            'marketing.waitlist_enabled' => false,
            'marketing.data_contact' => 'hello@example.com',
        ]);

        $this->get('/')->assertOk()
            ->assertSee('href="/kontakt"', false)
            ->assertSee(__('marketing.home.signup.closed_contact', [], 'sv'))
            ->assertSee('href="/register"', false)
            ->assertSee('href="/exempel-rapport"', false)
            ->assertDontSee('mailto:hello@example.com', false)
            ->assertDontSee('<form class="signup-form"', false);
    }

    public function test_language_switcher_keeps_the_current_page_for_all_languages(): void
    {
        foreach (config('marketing.locales') as $locale => $_metadata) {
            $path = LocalizedUrl::route('cleaning', $locale, false);
            $response = $this->get($path)->assertOk();

            foreach (config('marketing.locales') as $targetLocale => $_targetMetadata) {
                $target = LocalizedUrl::route('cleaning', $targetLocale, false);
                $response->assertSee('href="'.$target.'" lang="'.$targetLocale.'"', false);
            }
        }
    }

    public function test_old_polish_and_swedish_prefixed_paths_redirect_to_their_canonical_locales(): void
    {
        $this->get('/dla-firm-sprzatajacych')->assertStatus(301)->assertRedirect('/pl/dla-firm-sprzatajacych');
        $this->get('/wzor-raportu-przed-po')->assertStatus(301)->assertRedirect('/pl/wzor-raportu-przed-po');
        $this->get('/polityka-prywatnosci')->assertStatus(301)->assertRedirect('/pl/polityka-prywatnosci');
        $this->get('/sv')->assertStatus(301)->assertRedirect('/');
        $this->get('/sv/for-stadforetag')->assertStatus(301)->assertRedirect('/for-stadforetag');
        $this->get('/rapportmall-fore-efter')->assertStatus(301)->assertRedirect('/exempel-rapport');
        $this->get('/priser')->assertStatus(301)->assertRedirect('/#priser');
    }

    public function test_public_marketing_pages_do_not_label_photos_as_ai_generated(): void
    {
        foreach (['/', '/exempel-rapport', '/for-stadforetag', '/for-hantverkare', '/for-uthyrare', '/guider', '/guider/fotodokumentation-renovering', '/guider/fotodokumentation-uthyrning', '/guider/reklamation-flyttstadning', '/guider/fotodokumentation-byggstadning', '/guider/fotodokumentation-trappstadning', '/guider/tillaggsarbete-renovering', '/guider/fotodokumentation-bygg'] as $path) {
            $this->get($path)
                ->assertOk()
                ->assertDontSee('AI-demo', false)
                ->assertDontSee('AI-genererat', false);
        }

        $this->get('/for-stadforetag')->assertSee('Kök före städning', false);
    }

    public function test_homepage_shows_prices_photo_demos_and_the_company_footer(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('id="priser"', false)
            ->assertSee('href="/#priser"', false)
            ->assertSee('390 kr/mån', false)
            ->assertSee('790 kr/mån', false)
            ->assertSee('eller 3 900 kr/år', false)
            ->assertSee('eller 7 900 kr/år', false)
            ->assertSee('Rekommenderad', false)
            ->assertDontSee('Feedbackpilot', false)
            ->assertSee('1 användare', false)
            ->assertSee('obegränsade rapporter', false)
            ->assertSee('upp till 10 användare', false)
            ->assertSee('egen logga i rapporten', false)
            ->assertSee('14 dagar gratis utan kort. Ingen bindningstid.', false)
            ->assertSee('Betala per år och få två månader gratis', false)
            ->assertSee('Betalning sker mot faktura.', false)
            ->assertSee('class="hero-price"', false)
            ->assertDontSee('Fortnox', false)
            ->assertSee('Kom igång gratis', false)
            ->assertSee('href="/register"', false)
            ->assertSee('images/demo/kitchen-before-small.webp?v='.config('klartfoto.demo_asset_version'), false)
            ->assertSee('images/demo/kitchen-after-small.webp?v='.config('klartfoto.demo_asset_version'), false)
            ->assertSee('images/demo/example-report-phone.webp?v='.config('klartfoto.demo_asset_version'), false)
            ->assertSee('class="example-phone-frame"', false)
            ->assertSee('alt="Kök före städning"', false)
            ->assertSee('alt="Kök efter städning"', false)
            ->assertSee('images/renovation-detail-small.webp?v='.config('klartfoto.demo_asset_version'), false)
            ->assertSee('images/property-detail-small.webp?v='.config('klartfoto.demo_asset_version'), false)
            ->assertDontSee('images/demo/kitchen-before.svg', false)
            ->assertSee('Prodi Digital AB, org.nr 559214-9370, Tegelbrukets väg 41, 195 59 Märsta', false)
            ->assertSee('<!--email_off--><a href="mailto:kontakt@klartfoto.se">kontakt@klartfoto.se</a><!--/email_off-->', false)
            ->assertDontSee('/cdn-cgi/l/email-protection', false)
            ->assertDontSee('filip@prodi.se', false)
            ->assertSee('href="/integritetspolicy"', false);

        $this->get('/exempel-rapport')
            ->assertOk()
            ->assertSee('images/demo/example-kitchen-before.webp?v='.config('klartfoto.demo_asset_version'), false)
            ->assertSee('images/demo/example-kitchen-after.webp?v='.config('klartfoto.demo_asset_version'), false)
            ->assertSee('images/demo/example-bathroom-before.webp?v='.config('klartfoto.demo_asset_version'), false)
            ->assertSee('images/demo/company-logo.svg?v='.config('klartfoto.demo_asset_version'), false)
            ->assertDontSee('/installningar/logotyp', false)
            ->assertSee('class="example-report-flag"', false)
            ->assertSee('Exempel Städ AB', false)
            ->assertSee('href="tel:0701740605"', false)
            ->assertSee('>070-174 06 05</a>', false)
            ->assertSee('href="mailto:info@example.se"', false)
            ->assertSee('Org.nr 000000-0000 (exempel)', false)
            ->assertSee('Exempelgatan 4, 123 45 Exempelstad', false)
            ->assertSee('14 okt 2026 · kl. 09:30', false)
            ->assertSee('Lgh 1102, kök och badrum', false)
            ->assertSee('Sammanfattning', false)
            ->assertSee('Bänkskivan avtorkad', false)
            ->assertSee('alt="Kök före städning, med fläckar på hällen och disk i hon."', false)
            ->assertDontSee('class="printable-disclaimer"', false);

        $this->get('/for-stadforetag')
            ->assertOk()
            ->assertSee('images/cleaning-detail.webp?v='.config('klartfoto.demo_asset_version'), false)
            ->assertSee('alt="En person torkar av en köksbänk i ett ljust kök."', false)
            ->assertSee('Efter städning', false)
            ->assertSee('Exempelkund', false)
            ->assertSee('Exempelvägen 12', false)
            ->assertSee('12 mars 2026', false)
            ->assertSee('alt="Kök före städning"', false)
            ->assertSee('alt="Kök efter städning"', false)
            ->assertSee('Fotodokumentation för städföretag.', false)
            ->assertSee('images/demo/kitchen-before-small.webp?v='.config('klartfoto.demo_asset_version'), false)
            ->assertSee('images/demo/example-report-phone.webp?v='.config('klartfoto.demo_asset_version'), false)
            ->assertSee('class="example-phone-frame"', false);

        $this->get('/for-hantverkare')
            ->assertOk()
            ->assertSee('Efter utfört arbete', false)
            ->assertSee('Brf Lindgården', false)
            ->assertSee('Badrumsrenovering', false)
            ->assertSee('alt="En hantverkare arbetar med en träfönsterkarm under en renovering."', false)
            ->assertSee('Fotodokumentation för hantverkare.', false)
            ->assertSee('images/renovation-detail-small.webp?v='.config('klartfoto.demo_asset_version'), false)
            ->assertSee('images/demo/example-report-phone.webp?v='.config('klartfoto.demo_asset_version'), false)
            ->assertSee('class="example-phone-frame"', false)
            ->assertDontSee('Efter städning', false)
            ->assertDontSee('Exempelkund', false)
            ->assertDontSee('Exempelvägen 12', false)
            ->assertDontSee('Fotodokumentation för städföretag.', false)
            ->assertDontSee('images/demo/kitchen-before-small.webp', false);

        $this->get('/for-uthyrare')
            ->assertOk()
            ->assertSee('Inför nästa gäst', false)
            ->assertSee('Lägenhet 3B', false)
            ->assertSee('Incheckning 14:00', false)
            ->assertSee('alt="Entrén till en fastighet med grön dörr och stensteg."', false)
            ->assertSee('Fotodokumentation för uthyrare.', false)
            ->assertSee('images/property-detail-small.webp?v='.config('klartfoto.demo_asset_version'), false)
            ->assertSee('images/demo/example-report-phone.webp?v='.config('klartfoto.demo_asset_version'), false)
            ->assertSee('class="example-phone-frame"', false)
            ->assertDontSee('Efter städning', false)
            ->assertDontSee('Exempelkund', false)
            ->assertDontSee('Fotodokumentation för städföretag.', false)
            ->assertDontSee('images/demo/kitchen-after-small.webp', false);

        $this->get('/pl')
            ->assertOk()
            ->assertSee('390 kr/mies. bez VAT', false)
            ->assertSee('790 kr/mies. bez VAT', false)
            ->assertSee('lub 7 900 kr/rok', false)
            ->assertDontSee('kr/mån', false)
            ->assertDontSee('Pilotaż', false)
            ->assertSee('Usługa jest przeznaczona dla firm działających w Szwecji i rozliczana w koronach szwedzkich (SEK).', false)
            ->assertSee('firm sprzątających', false)
            ->assertDontSee('usługowych', false);

        config(['klartfoto.provider_contact_email' => null]);
        $this->get('/integritetspolicy')
            ->assertOk()
            ->assertSee('Prodi Digital AB', false)
            ->assertSee('foton av kundens hem', false)
            ->assertSee('eventuellt företagsnamn', false)
            ->assertSee('vår e-posttjänst', false)
            ->assertSee('Formuläret sparar ingen kopia i Klartfotos databas', false)
            ->assertDontSee('mailto:', false);

        config(['klartfoto.provider_contact_email' => 'privacy@klartfoto.se']);
        $this->get('/integritetspolicy')
            ->assertOk()
            ->assertSee('mailto:privacy@klartfoto.se', false);

        config(['klartfoto.pricing_visible' => false]);
        $this->get('/')
            ->assertOk()
            ->assertDontSee('id="priser"', false)
            ->assertDontSee('290 kr/mån', false);
    }

    public function test_contact_page_renders_the_public_address_as_a_server_side_mailto(): void
    {
        $anchor = '<!--email_off--><a href="mailto:kontakt@klartfoto.se">kontakt@klartfoto.se</a><!--/email_off-->';
        $html = $this->get('/kontakt')->assertOk()->getContent();

        $this->assertSame(2, substr_count($html, $anchor));
        $this->assertStringNotContainsString('/cdn-cgi/l/email-protection', $html);
        $this->assertStringNotContainsString('email-decode.min.js', $html);
        $this->assertStringNotContainsString('filip@prodi.se', $html);
    }

    public function test_polish_privacy_page_uses_verified_provider_contact_when_optional_marketing_fields_are_empty(): void
    {
        config([
            'marketing.data_controller' => null,
            'marketing.data_contact' => null,
            'klartfoto.provider_contact_email' => 'kontakt@klartfoto.se',
        ]);

        $this->get('/pl/polityka-prywatnosci')->assertOk()
            ->assertSee('Administratorem danych jest Prodi Digital AB', false)
            ->assertSee('mailto:kontakt@klartfoto.se', false)
            ->assertSee('Wiadomości z formularza kontaktowego', false)
            ->assertDontSee('Na tej stronie nie podano danych kontaktowych', false);
    }

    public function test_homepage_slider_description_is_screen_reader_only(): void
    {
        $html = $this->get('/')->assertOk()->getContent();
        $description = 'Till vänster visas 54 procent av bilden före arbetet och till höger bilden efter arbetet.';
        $previous = libxml_use_internal_errors(true);
        $document = new DOMDocument;
        $document->loadHTML($html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new DOMXPath($document);
        $nodes = $xpath->query('//*[@data-comparison-description]');

        $this->assertNotFalse($nodes);
        $this->assertSame(1, $nodes->length);
        $descriptionNode = $nodes->item(0);
        $this->assertInstanceOf(DOMElement::class, $descriptionNode);
        $this->assertSame('comparison-description', $descriptionNode->getAttribute('id'));
        $this->assertSame('sr-only', $descriptionNode->getAttribute('class'));
        $this->assertSame($description, trim($descriptionNode->textContent ?? ''));
        $this->assertSame('', $descriptionNode->getAttribute('aria-label'));
        $this->assertSame('polite', $descriptionNode->getAttribute('aria-live'));
        $this->assertSame(0, $xpath->query('ancestor::*[contains(concat(" ", normalize-space(@class), " "), " comparison-frame ")]', $descriptionNode)->length);
        $this->assertSame(1, substr_count($html, $description));

        $control = $xpath->query('//*[@data-comparison]//input[@type="range"]')->item(0);
        $this->assertInstanceOf(DOMElement::class, $control);
        $this->assertSame('comparison-description', $control->getAttribute('aria-describedby'));
        $this->assertSame('54 procent före, resten efter', $control->getAttribute('aria-valuetext'));

        $css = file_get_contents(resource_path('css/site.css'));
        $this->assertIsString($css);
        $start = strpos($css, '.sr-only {');
        $this->assertNotFalse($start);
        $rule = substr($css, $start, strpos($css, '}', $start) - $start);
        $this->assertStringContainsString('position: absolute;', $rule);
        $this->assertStringContainsString('width: 1px;', $rule);
        $this->assertStringContainsString('height: 1px;', $rule);
        $this->assertStringContainsString('overflow: hidden;', $rule);
        $this->assertStringContainsString('clip: rect(0, 0, 0, 0);', $rule);
        $this->assertStringContainsString('clip-path: none;', $rule);
    }

    public function test_unknown_localized_slug_and_unknown_locale_are_real_404_responses(): void
    {
        $this->get('/en/no-such-page')->assertNotFound()->assertSee('<html lang="en">', false);
        $this->get('/unknown/for-something')->assertNotFound();
        $this->get('/no-such-page')->assertNotFound()->assertSee('Sidan kunde inte hittas');
    }

    public function test_canonical_and_hreflang_stay_on_configured_domain_for_untrusted_host(): void
    {
        config(['app.url' => 'https://klartfoto.example']);

        $html = $this->get('https://untrusted.example/en/for-cleaning-companies')->assertOk()->getContent();

        $this->assertStringContainsString('rel="canonical" href="https://klartfoto.example/en/for-cleaning-companies"', $html);
        $this->assertStringContainsString('hreflang="sv" href="https://klartfoto.example/for-stadforetag"', $html);
        $this->assertStringContainsString('property="og:url" content="https://klartfoto.example/en/for-cleaning-companies"', $html);
    }

    public function test_local_robots_blocks_crawling_and_sitemap_is_unavailable(): void
    {
        $this->get('/robots.txt')->assertOk()->assertSeeText("User-agent: *\nDisallow: /");
        $this->get('/sitemap.xml')->assertNotFound();
    }

    public function test_production_sitemap_lists_swedish_and_polish_urls_including_privacy(): void
    {
        app()->detectEnvironment(fn () => 'production');
        config([
            'app.url' => 'https://klartfoto.example',
            'marketing.indexing_enabled' => false,
        ]);

        $response = $this->get('/sitemap.xml')->assertOk()->assertHeader('content-type', 'application/xml; charset=UTF-8');
        $xml = $response->getContent();

        $this->assertSame(24, substr_count($xml, '<url>'));
        $this->assertStringContainsString('<loc>https://klartfoto.example/</loc>', $xml);
        $this->assertStringContainsString('<loc>https://klartfoto.example/exempel-rapport</loc>', $xml);
        $this->assertStringContainsString('<loc>https://klartfoto.example/integritetspolicy</loc>', $xml);
        $this->assertStringContainsString('<loc>https://klartfoto.example/villkor</loc>', $xml);
        $this->assertStringContainsString('<loc>https://klartfoto.example/kontakt</loc>', $xml);
        $this->assertStringContainsString('<loc>https://klartfoto.example/pl/kontakt</loc>', $xml);
        $this->assertSame(1, substr_count($xml, '<loc>https://klartfoto.example/guider</loc>'));
        $this->assertSame(1, substr_count($xml, '<loc>https://klartfoto.example/guider/fotodokumentation-stadning</loc>'));
        $this->assertSame(1, substr_count($xml, '<loc>https://klartfoto.example/guider/fotodokumentation-renovering</loc>'));
        $this->assertSame(1, substr_count($xml, '<loc>https://klartfoto.example/guider/fotodokumentation-uthyrning</loc>'));
        $this->assertSame(1, substr_count($xml, '<loc>https://klartfoto.example/guider/reklamation-flyttstadning</loc>'));
        $this->assertSame(1, substr_count($xml, '<loc>https://klartfoto.example/guider/fotodokumentation-byggstadning</loc>'));
        $this->assertSame(1, substr_count($xml, '<loc>https://klartfoto.example/guider/fotodokumentation-trappstadning</loc>'));
        $this->assertSame(1, substr_count($xml, '<loc>https://klartfoto.example/guider/tillaggsarbete-renovering</loc>'));
        $this->assertSame(1, substr_count($xml, '<loc>https://klartfoto.example/guider/fotodokumentation-bygg</loc>'));
        $this->assertStringContainsString('https://klartfoto.example/for-stadforetag', $xml);
        $this->assertStringContainsString('<loc>https://klartfoto.example/pl/dla-firm-sprzatajacych</loc>', $xml);
        $this->assertStringContainsString('<loc>https://klartfoto.example/pl/polityka-prywatnosci</loc>', $xml);
        $this->assertStringNotContainsString('/en/', $xml);
        $this->assertStringNotContainsString('/de/', $xml);
        $this->assertStringNotContainsString('/nb/', $xml);
        $this->assertStringNotContainsString('/da/', $xml);
        $this->assertStringNotContainsString('/fi/', $xml);
        $this->assertStringNotContainsString('datenschutz', $xml);
        $this->assertStringContainsString('<loc>https://klartfoto.example/guider/fotodokumentation-stadning</loc><lastmod>2026-10-16</lastmod>', $xml);
        $this->assertStringContainsString('<loc>https://klartfoto.example/guider/fotodokumentation-renovering</loc><lastmod>2026-10-29</lastmod>', $xml);
        $this->assertStringContainsString('<loc>https://klartfoto.example/guider/fotodokumentation-uthyrning</loc><lastmod>2026-11-01</lastmod>', $xml);
        $this->assertStringContainsString('<loc>https://klartfoto.example/guider/reklamation-flyttstadning</loc><lastmod>2026-11-04</lastmod>', $xml);
        $this->assertStringContainsString('<loc>https://klartfoto.example/guider/fotodokumentation-byggstadning</loc><lastmod>2026-11-07</lastmod>', $xml);
        $this->assertStringContainsString('<loc>https://klartfoto.example/guider/fotodokumentation-trappstadning</loc><lastmod>2026-11-11</lastmod>', $xml);
        $this->assertStringContainsString('<loc>https://klartfoto.example/guider/tillaggsarbete-renovering</loc><lastmod>2026-11-15</lastmod>', $xml);
        $this->assertStringContainsString('<loc>https://klartfoto.example/guider/fotodokumentation-bygg</loc><lastmod>2026-12-08</lastmod>', $xml);
        $this->assertDoesNotMatchRegularExpression('#<loc>(?!https://)#', $xml);

        $this->get('/robots.txt')->assertOk()->assertSee('Sitemap: https://klartfoto.example/sitemap.xml', false);
    }

    public function test_production_replaces_a_local_base_url_and_allows_indexing(): void
    {
        app()->detectEnvironment(fn () => 'production');
        config([
            'app.url' => 'http://klartfoto.test',
            'marketing.base_url' => 'http://klartfoto.test',
            'marketing.indexing_enabled' => false,
        ]);

        $html = $this->get('/')->assertOk()->getContent();
        $schema = $this->structuredData($html);

        $this->assertSame('https://klartfoto.se/', $schema['@graph'][0]['url']);
        $this->assertSame('kontakt@klartfoto.se', $schema['@graph'][0]['email']);
        $this->assertStringContainsString('rel="canonical" href="https://klartfoto.se/"', $html);
        $this->assertStringContainsString('name="robots" content="index,follow,max-image-preview:large"', $html);
        $this->assertStringContainsString('property="og:url" content="https://klartfoto.se/"', $html);

        $this->get('/integritet')->assertStatus(301)->assertRedirect('/integritetspolicy');
        $this->get('/integritetspolicy')->assertOk()
            ->assertSee('name="robots" content="index,follow,max-image-preview:large"', false);
        $this->get('/en/privacy')->assertOk()
            ->assertSee('name="robots" content="noindex,follow"', false);
        $this->get('/pl/polityka-prywatnosci')->assertOk()
            ->assertSee('name="robots" content="index,follow,max-image-preview:large"', false);

        $this->get('/robots.txt')->assertOk()->assertSee("User-agent: *\nAllow: /\n\nSitemap: https://klartfoto.se/sitemap.xml", false);

        $sitemap = $this->get('/sitemap.xml')->assertOk()->getContent();
        $this->assertStringContainsString('<loc>https://klartfoto.se/</loc>', $sitemap);
        $this->assertStringContainsString('<loc>https://klartfoto.se/guider</loc>', $sitemap);
        $this->assertStringContainsString('<loc>https://klartfoto.se/guider/fotodokumentation-stadning</loc><lastmod>2026-10-16</lastmod>', $sitemap);
        $this->assertStringContainsString('<loc>https://klartfoto.se/guider/fotodokumentation-renovering</loc><lastmod>2026-10-29</lastmod>', $sitemap);
        $this->assertStringContainsString('<loc>https://klartfoto.se/guider/fotodokumentation-uthyrning</loc><lastmod>2026-11-01</lastmod>', $sitemap);
        $this->assertStringContainsString('<loc>https://klartfoto.se/guider/reklamation-flyttstadning</loc><lastmod>2026-11-04</lastmod>', $sitemap);
        $this->assertStringContainsString('<loc>https://klartfoto.se/guider/fotodokumentation-byggstadning</loc><lastmod>2026-11-07</lastmod>', $sitemap);
        $this->assertStringContainsString('<loc>https://klartfoto.se/guider/fotodokumentation-trappstadning</loc><lastmod>2026-11-11</lastmod>', $sitemap);
        $this->assertStringContainsString('<loc>https://klartfoto.se/guider/tillaggsarbete-renovering</loc><lastmod>2026-11-15</lastmod>', $sitemap);
        $this->assertStringContainsString('<loc>https://klartfoto.se/guider/fotodokumentation-bygg</loc><lastmod>2026-12-08</lastmod>', $sitemap);
        $this->assertStringContainsString('<loc>https://klartfoto.se/guider</loc><lastmod>2026-12-08</lastmod>', $sitemap);
        $this->assertStringNotContainsString('klartfoto.test', $sitemap);
    }

    public function test_swedish_cleaning_photo_guide_is_an_indexable_article(): void
    {
        app()->detectEnvironment(fn () => 'production');

        $html = $this->get('/guider/fotodokumentation-stadning')->assertOk()->getContent();
        $document = $this->htmlDocument($html);
        $xpath = new DOMXPath($document);
        $h1 = $xpath->query('//h1');
        $schema = $this->structuredData($html);
        $types = array_column($schema['@graph'], '@type');
        $faq = collect($schema['@graph'])->firstWhere('@type', 'FAQPage');
        $article = collect($schema['@graph'])->firstWhere('@type', 'Article');
        $breadcrumb = collect($schema['@graph'])->firstWhere('@type', 'BreadcrumbList');
        $faqNode = $xpath->query('//*[@id="guide-faq"]')->item(0);

        $this->assertNotFalse($h1);
        $this->assertSame(1, $h1->length);
        $this->assertInstanceOf(DOMElement::class, $h1->item(0));
        $this->assertSame('Fotodokumentation vid städning med före- och efterbilder', trim($h1->item(0)->textContent ?? ''));
        $this->assertStringContainsString('<html lang="sv">', $html);
        $this->assertStringContainsString('<title>Fotodokumentation vid städning: före- och efterbilder | Klartfoto</title>', $html);
        $this->assertStringContainsString('name="description" content="Så tar du före- och efterbilder vid städning, samlar en städrapport och delar den med kunden. Checklista, reklamationsunderlag och GDPR-vanor."', $html);
        $this->assertStringContainsString('rel="canonical" href="https://klartfoto.se/guider/fotodokumentation-stadning"', $html);
        $this->assertStringContainsString('property="og:type" content="article"', $html);
        $this->assertStringContainsString('property="og:title" content="Fotodokumentation vid städning: före- och efterbilder | Klartfoto"', $html);
        $this->assertStringContainsString('property="og:description" content="Så tar du före- och efterbilder vid städning, samlar en städrapport och delar den med kunden. Checklista, reklamationsunderlag och GDPR-vanor."', $html);
        $this->assertStringContainsString('property="og:url" content="https://klartfoto.se/guider/fotodokumentation-stadning"', $html);
        $this->assertStringContainsString('property="og:locale" content="sv_SE"', $html);
        $this->assertStringContainsString('property="article:published_time" content="2026-10-16"', $html);
        $this->assertStringContainsString('property="article:modified_time" content="2026-10-16"', $html);
        $this->assertStringContainsString('<time datetime="2026-10-16">Publicerad 16 oktober 2026</time>', $html);
        $this->assertStringNotContainsString('>Uppdaterad 16 oktober 2026</time>', $html);
        $this->assertSame(1, substr_count($html, '<time datetime="2026-10-16">'));
        $this->assertStringContainsString('name="robots" content="index,follow,max-image-preview:large"', $html);
        $this->assertStringContainsString('property="og:image" content="https://klartfoto.se/images/guides/exempel-rapport.jpg?v='.config('klartfoto.demo_asset_version').'"', $html);
        $this->assertStringContainsString('href="/exempel-rapport"', $html);
        $this->assertStringContainsString('href="/integritetspolicy"', $html);
        $this->assertStringContainsString('href="/for-stadforetag"', $html);
        $this->assertStringContainsString('https://www.imy.se/verksamhet/dataskydd/det-har-galler-enligt-gdpr/de-registrerades-rattigheter', $html);
        $this->assertStringContainsString('Du måste informera kunden om att bilder tas.', $html);
        $this->assertStringContainsString('Spara originalbilderna oskurna.', $html);
        $this->assertStringContainsString('Slipp ord mot ord när kunden reklamerar.', $html);
        $this->assertStringNotContainsString('rel="alternate"', $html);
        $this->assertContains('Article', $types);
        $this->assertContains('FAQPage', $types);
        $this->assertContains('BreadcrumbList', $types);
        $this->assertIsArray($article);
        $this->assertSame('Fotodokumentation vid städning med före- och efterbilder', $article['headline']);
        $this->assertSame('2026-10-16', $article['datePublished']);
        $this->assertSame('2026-10-16', $article['dateModified']);
        $this->assertSame('sv-SE', $article['inLanguage']);
        $this->assertIsArray($breadcrumb);
        $this->assertCount(3, $breadcrumb['itemListElement']);
        $this->assertSame('Startsida', $breadcrumb['itemListElement'][0]['name']);
        $this->assertSame('https://klartfoto.se/guider/fotodokumentation-stadning', $breadcrumb['itemListElement'][2]['item']);
        $this->assertSame(['@id' => 'https://klartfoto.se/#organization'], $article['author']);
        $this->assertSame('https://klartfoto.se/images/guides/exempel-rapport.jpg?v='.config('klartfoto.demo_asset_version'), $article['image']);
        $this->assertNotContains('Person', $types);
        $this->assertIsArray($faq);
        $this->assertCount(6, $faq['mainEntity']);
        $this->assertInstanceOf(DOMElement::class, $faqNode);

        foreach ($faq['mainEntity'] as $question) {
            $this->assertStringContainsString($question['name'], $faqNode->textContent ?? '');
            $this->assertStringContainsString($question['acceptedAnswer']['text'], $faqNode->textContent ?? '');
        }

        $articleNode = $xpath->query('//article[contains(concat(" ", normalize-space(@class), " "), " guide-article ")]')->item(0);
        $this->assertInstanceOf(DOMElement::class, $articleNode);
        $articleHtml = $document->saveHTML($articleNode);
        $this->assertIsString($articleHtml);
        $this->assertStringContainsString('Av Klartfoto-teamet', $articleHtml);
        $this->assertStringContainsString('>Startsida</a>', $articleHtml);
        $this->assertStringContainsString('href="/register"', $articleHtml);
        $this->assertSame(2, substr_count($articleHtml, 'href="/register"'));
        $this->assertSame(2, substr_count($articleHtml, 'Kom igång gratis'));
        $this->assertStringNotContainsString('href="/#signup"', $articleHtml);
        $this->assertStringNotContainsString('Anmäl intresse', $articleHtml);
        $this->assertStringNotContainsString('↗', $articleHtml);
        $this->assertStringNotContainsString('reklamation fastnar', $articleHtml);
        $this->assertStringNotContainsString('Bilden avgör inte hela avtalet', $articleHtml);
        $this->assertStringNotContainsString('innan länken går', $articleHtml);
        $this->assertStringContainsString('Läs också', $articleHtml);
        $this->assertStringContainsString('<a href="/guider/fotodokumentation-renovering">Fotodokumentation vid renovering – före- och efterbilder till kunden</a>', $articleHtml);
        $this->assertStringContainsString('<a href="/guider/fotodokumentation-uthyrning">Fotodokumentation mellan gäster – visa värden att bostaden är klar</a>', $articleHtml);
        $this->assertStringContainsString('<a href="/guider/reklamation-flyttstadning">Reklamation av flyttstädning: så bemöter städfirman den med bilder</a>', $articleHtml);
        $this->assertStringContainsString('<a href="/guider/fotodokumentation-byggstadning">Fotodokumentation vid byggstädning: före- och efterbilder inför överlämning</a>', $articleHtml);
        $this->assertStringContainsString('<a href="/guider/fotodokumentation-trappstadning">Trappstädning i BRF: fotorapport som visar styrelsen att det är gjort</a>', $articleHtml);
        $this->assertStringContainsString('<table class="guide-steps">', $articleHtml);
        $this->assertStringContainsString('images/guides/exempel-rapport.jpg?v='.config('klartfoto.demo_asset_version'), $articleHtml);
        $this->assertStringContainsString('images/guides/kok-fore.svg?v='.config('klartfoto.demo_asset_version'), $articleHtml);
        $this->assertStringContainsString('images/guides/badrum-efter.svg?v='.config('klartfoto.demo_asset_version'), $articleHtml);
        $this->assertStringContainsString('images/guides/hall-fore.svg?v='.config('klartfoto.demo_asset_version'), $articleHtml);
        $this->assertGreaterThanOrEqual(4, substr_count($articleHtml, '>Exempel<'));
        $relatedNode = $xpath->query('//section[contains(@class, "guide-related")]')->item(0);
        $this->assertInstanceOf(DOMElement::class, $relatedNode);
        $relatedNode->parentNode?->removeChild($relatedNode);
        $words = preg_split('/\s+/u', trim($articleNode->textContent ?? ''), -1, PREG_SPLIT_NO_EMPTY);
        $this->assertIsArray($words);
        $this->assertGreaterThanOrEqual(1000, count($words));
        $this->assertLessThanOrEqual(1400, count($words));
    }

    public function test_swedish_renovation_photo_guide_is_an_indexable_article(): void
    {
        app()->detectEnvironment(fn () => 'production');

        $html = $this->get('/guider/fotodokumentation-renovering')->assertOk()->getContent();
        $document = $this->htmlDocument($html);
        $xpath = new DOMXPath($document);
        $h1 = $xpath->query('//h1');
        $schema = $this->structuredData($html);
        $types = array_column($schema['@graph'], '@type');
        $article = collect($schema['@graph'])->firstWhere('@type', 'Article');
        $breadcrumb = collect($schema['@graph'])->firstWhere('@type', 'BreadcrumbList');
        $description = 'Så dokumenterar du ett renoveringsjobb med före- och efterbilder: vad du ska fotografera, hur du får med dolda arbeten och hur du lämnar över en tydlig rapport till kunden eller BRF:en.';

        $this->assertNotFalse($h1);
        $this->assertSame(1, $h1->length);
        $this->assertInstanceOf(DOMElement::class, $h1->item(0));
        $this->assertSame('Fotodokumentation vid renovering – före- och efterbilder till kunden', trim($h1->item(0)->textContent ?? ''));
        $this->assertStringContainsString('<html lang="sv">', $html);
        $this->assertStringContainsString('<title>Fotodokumentation vid renovering – före- och efterbilder till kunden | Klartfoto</title>', $html);
        $this->assertStringContainsString('name="description" content="'.$description.'"', $html);
        $this->assertStringContainsString('rel="canonical" href="https://klartfoto.se/guider/fotodokumentation-renovering"', $html);
        $this->assertStringContainsString('property="og:type" content="article"', $html);
        $this->assertStringContainsString('property="og:title" content="Fotodokumentation vid renovering – före- och efterbilder till kunden | Klartfoto"', $html);
        $this->assertStringContainsString('property="og:description" content="'.$description.'"', $html);
        $this->assertStringContainsString('property="og:url" content="https://klartfoto.se/guider/fotodokumentation-renovering"', $html);
        $this->assertStringContainsString('property="og:locale" content="sv_SE"', $html);
        $this->assertStringContainsString('property="og:image" content="https://klartfoto.se/images/guides/exempel-rapport.jpg?v='.config('klartfoto.demo_asset_version').'"', $html);
        $this->assertStringContainsString('property="article:published_time" content="2026-10-29"', $html);
        $this->assertStringContainsString('property="article:modified_time" content="2026-10-29"', $html);
        $this->assertStringContainsString('<time datetime="2026-10-29">Publicerad 29 oktober 2026</time>', $html);
        $this->assertStringNotContainsString('Uppdaterad 29 oktober 2026', $html);
        $this->assertStringContainsString('name="robots" content="index,follow,max-image-preview:large"', $html);
        $this->assertStringNotContainsString('rel="alternate"', $html);
        $this->assertContains('Article', $types);
        $this->assertContains('BreadcrumbList', $types);
        $this->assertNotContains('FAQPage', $types);
        $this->assertNotContains('Person', $types);
        $this->assertIsArray($article);
        $this->assertSame('Fotodokumentation vid renovering – före- och efterbilder till kunden', $article['headline']);
        $this->assertSame($description, $article['description']);
        $this->assertSame('2026-10-29', $article['datePublished']);
        $this->assertSame('2026-10-29', $article['dateModified']);
        $this->assertSame('sv-SE', $article['inLanguage']);
        $this->assertSame(['@id' => 'https://klartfoto.se/#organization'], $article['author']);
        $this->assertIsArray($breadcrumb);
        $this->assertSame(
            [
                ['Startsida', 'https://klartfoto.se/'],
                ['Guider', 'https://klartfoto.se/guider'],
                ['Fotodokumentation vid renovering', 'https://klartfoto.se/guider/fotodokumentation-renovering'],
            ],
            array_map(fn (array $crumb): array => [$crumb['name'], $crumb['item']], $breadcrumb['itemListElement']),
        );

        $articleNode = $xpath->query('//article[contains(concat(" ", normalize-space(@class), " "), " guide-article ")]')->item(0);
        $this->assertInstanceOf(DOMElement::class, $articleNode);
        $articleHtml = $document->saveHTML($articleNode);
        $this->assertIsString($articleHtml);
        $articleText = preg_replace('/\s+/u', ' ', $articleNode->textContent ?? '');
        $this->assertIsString($articleText);

        $this->assertStringContainsString('Av Klartfoto-teamet', $articleText);
        $this->assertStringContainsString('<a href="/">Startsida</a>', $articleHtml);
        $this->assertStringContainsString('<a href="/guider">Guider</a>', $articleHtml);
        $this->assertStringContainsString('<a href="/for-hantverkare">sidan för hantverkare</a>', $articleHtml);
        $this->assertStringContainsString('<a href="/exempel-rapport">exempelrapporten</a>', $articleHtml);
        $this->assertStringContainsString('<a href="/integritetspolicy">integritetspolicyn</a>', $articleHtml);
        $this->assertStringContainsString('<a href="https://www.gvk.se">GVK</a>', $articleHtml);
        $this->assertStringContainsString('<a href="https://www.sakervatten.se">Säker Vatten</a>', $articleHtml);
        $this->assertStringContainsString('<a href="https://www.imy.se">Integritetsskyddsmyndigheten (IMY)</a>', $articleHtml);
        $this->assertStringContainsString('<a href="/guider/fotodokumentation-stadning">Fotodokumentation vid städning med före- och efterbilder</a>', $articleHtml);
        $this->assertStringContainsString('<a href="/exempel-rapport">Exempelrapport</a>', $articleHtml);
        $this->assertSame(1, substr_count($articleHtml, 'href="/register"'));
        $this->assertSame(1, substr_count($articleHtml, 'Kom igång gratis'));
        $this->assertLessThan(
            strpos($articleHtml, 'Personuppgifter i bild'),
            strpos($articleHtml, 'class="button button-lime" href="/register"'),
        );
        $this->assertGreaterThan(
            strpos($articleHtml, 'Se hur det ser ut i'),
            strpos($articleHtml, 'class="button button-lime" href="/register"'),
        );
        $this->assertStringContainsString('<li><strong>Dolda arbeten försvinner.</strong> Tätskikt, rör, el och reglar täcks över.', $articleHtml);
        $this->assertStringContainsString('<ol class="guide-ordered">', $articleHtml);
        $this->assertStringContainsString('När ett renoveringsjobb är klart ser kunden bara ytan', $articleText);
        $this->assertStringContainsString('Bilderna ersätter inte avtal, egenkontroll eller intyg.', $articleText);
        $this->assertStringContainsString('Hundra bilder utan ordning hjälper ingen.', $articleText);
        $this->assertStringNotContainsString('Historia zmian', $html);
        $this->assertStringNotContainsString('Kiko', $html);
        $this->assertStringNotContainsString('[Kom igång gratis]', $html);
        $this->assertDoesNotMatchRegularExpression('/\bAI\b/u', $articleText);
        $this->assertStringNotContainsString('guide-steps', $articleHtml);
        $this->assertStringNotContainsString('guide-faq', $articleHtml);
        $this->assertInternalLinksOmitTheExternalMark($html);
    }

    public function test_swedish_rental_photo_guide_is_an_indexable_article(): void
    {
        app()->detectEnvironment(fn () => 'production');

        $html = $this->get('/guider/fotodokumentation-uthyrning')->assertOk()->getContent();
        $document = $this->htmlDocument($html);
        $xpath = new DOMXPath($document);
        $h1 = $xpath->query('//h1');
        $schema = $this->structuredData($html);
        $types = array_column($schema['@graph'], '@type');
        $article = collect($schema['@graph'])->firstWhere('@type', 'Article');
        $breadcrumb = collect($schema['@graph'])->firstWhere('@type', 'BreadcrumbList');
        $description = 'Så dokumenterar du en uthyrd bostad mellan två gäster: vad du fotograferar efter utcheckning och efter städning, hur skador noteras och hur värden får en rapport via länk.';

        $this->assertNotFalse($h1);
        $this->assertSame(1, $h1->length);
        $this->assertInstanceOf(DOMElement::class, $h1->item(0));
        $this->assertSame('Fotodokumentation mellan gäster: visa värden att bostaden är klar', trim($h1->item(0)->textContent ?? ''));
        $this->assertStringContainsString('<html lang="sv">', $html);
        $this->assertStringContainsString('<title>Fotodokumentation mellan gäster: visa värden att bostaden är klar | Klartfoto</title>', $html);
        $this->assertStringContainsString('name="description" content="'.$description.'"', $html);
        $this->assertStringContainsString('rel="canonical" href="https://klartfoto.se/guider/fotodokumentation-uthyrning"', $html);
        $this->assertStringContainsString('property="og:type" content="article"', $html);
        $this->assertStringContainsString('property="og:url" content="https://klartfoto.se/guider/fotodokumentation-uthyrning"', $html);
        $this->assertStringContainsString('property="og:image" content="https://klartfoto.se/images/guides/exempel-rapport.jpg?v='.config('klartfoto.demo_asset_version').'"', $html);
        $this->assertStringContainsString('property="article:published_time" content="2026-11-01"', $html);
        $this->assertStringContainsString('property="article:modified_time" content="2026-11-01"', $html);
        $this->assertStringContainsString('<time datetime="2026-11-01">Publicerad 1 november 2026</time>', $html);
        $this->assertStringContainsString('name="robots" content="index,follow,max-image-preview:large"', $html);
        $this->assertStringNotContainsString('rel="alternate"', $html);
        $this->assertContains('Article', $types);
        $this->assertContains('BreadcrumbList', $types);
        $this->assertNotContains('FAQPage', $types);
        $this->assertIsArray($article);
        $this->assertSame('Fotodokumentation mellan gäster: visa värden att bostaden är klar', $article['headline']);
        $this->assertSame('2026-11-01', $article['datePublished']);
        $this->assertSame('2026-11-01', $article['dateModified']);
        $this->assertIsArray($breadcrumb);
        $this->assertSame(
            [
                ['Startsida', 'https://klartfoto.se/'],
                ['Guider', 'https://klartfoto.se/guider'],
                ['Fotodokumentation mellan gäster', 'https://klartfoto.se/guider/fotodokumentation-uthyrning'],
            ],
            array_map(fn (array $crumb): array => [$crumb['name'], $crumb['item']], $breadcrumb['itemListElement']),
        );

        $articleNode = $xpath->query('//article[contains(concat(" ", normalize-space(@class), " "), " guide-article ")]')->item(0);
        $this->assertInstanceOf(DOMElement::class, $articleNode);
        $articleHtml = $document->saveHTML($articleNode);
        $this->assertIsString($articleHtml);
        $articleText = preg_replace('/\s+/u', ' ', $articleNode->textContent ?? '');
        $this->assertIsString($articleText);

        $this->assertStringContainsString('<a href="/for-uthyrare">sidan för uthyrare</a>', $articleHtml);
        $this->assertStringContainsString('<a href="/guider/fotodokumentation-stadning">guiden om fotodokumentation vid städning</a>', $articleHtml);
        $this->assertStringContainsString('<a href="/exempel-rapport">exempelrapporten</a>', $articleHtml);
        $this->assertStringContainsString('<a href="/integritetspolicy">integritetspolicyn</a>', $articleHtml);
        $this->assertStringContainsString('<a href="https://www.imy.se">Integritetsskyddsmyndigheten (IMY)</a>', $articleHtml);
        $this->assertStringContainsString('<a href="/register">Skapa ett konto</a>', $articleHtml);
        $this->assertStringContainsString('<a href="/kontakt">kontakta oss</a>', $articleHtml);
        $this->assertStringContainsString('Checklista för ett byte mellan gäster', $articleText);
        $this->assertStringContainsString('Rapporten skickad till värden samma dag', $articleText);
        $this->assertStringContainsString('Läs också', $articleText);
        $this->assertStringContainsString('<a href="/guider/fotodokumentation-stadning">Fotodokumentation vid städning med före- och efterbilder</a>', $articleHtml);
        $this->assertLessThan(
            strpos($articleHtml, 'href="/register"'),
            strpos($articleHtml, 'Rapporten skickad till värden samma dag'),
        );
        $this->assertDoesNotMatchRegularExpression('/\bAI\b/u', $articleText);
        $this->assertStringNotContainsString('Kiko', $html);
        $this->assertStringNotContainsString('guide-steps', $articleHtml);
        $this->assertStringNotContainsString('guide-faq', $articleHtml);
        $this->assertInternalLinksOmitTheExternalMark($html);
    }

    public function test_swedish_move_out_complaint_guide_is_an_indexable_article(): void
    {
        app()->detectEnvironment(fn () => 'production');

        $html = $this->get('/guider/reklamation-flyttstadning')->assertOk()->getContent();
        $document = $this->htmlDocument($html);
        $xpath = new DOMXPath($document);
        $h1 = $xpath->query('//h1');
        $schema = $this->structuredData($html);
        $types = array_column($schema['@graph'], '@type');
        $article = collect($schema['@graph'])->firstWhere('@type', 'Article');
        $breadcrumb = collect($schema['@graph'])->firstWhere('@type', 'BreadcrumbList');
        $title = 'Reklamation av flyttstädning: så bemöter städfirman den med bilder';
        $description = 'När kunden reklamerar en flyttstädning: vad konsumenttjänstlagen säger, hur du svarar skriftligt, erbjuder omstädning och visar före- och efterbilder om ärendet går till ARN.';

        $this->assertNotFalse($h1);
        $this->assertSame(1, $h1->length);
        $this->assertInstanceOf(DOMElement::class, $h1->item(0));
        $this->assertSame($title, trim($h1->item(0)->textContent ?? ''));
        $this->assertStringContainsString('<html lang="sv">', $html);
        $this->assertStringContainsString('<title>'.$title.' | Klartfoto</title>', $html);
        $this->assertStringContainsString('name="description" content="'.$description.'"', $html);
        $this->assertStringContainsString('rel="canonical" href="https://klartfoto.se/guider/reklamation-flyttstadning"', $html);
        $this->assertStringContainsString('property="og:type" content="article"', $html);
        $this->assertStringContainsString('property="og:url" content="https://klartfoto.se/guider/reklamation-flyttstadning"', $html);
        $this->assertStringContainsString('property="og:image" content="https://klartfoto.se/images/guides/exempel-rapport.jpg?v='.config('klartfoto.demo_asset_version').'"', $html);
        $this->assertStringContainsString('property="article:published_time" content="2026-11-04"', $html);
        $this->assertStringContainsString('property="article:modified_time" content="2026-11-04"', $html);
        $this->assertStringContainsString('<time datetime="2026-11-04">Publicerad 4 november 2026</time>', $html);
        $this->assertStringContainsString('name="robots" content="index,follow,max-image-preview:large"', $html);
        $this->assertStringNotContainsString('rel="alternate"', $html);
        $this->assertContains('Article', $types);
        $this->assertContains('BreadcrumbList', $types);
        $this->assertNotContains('FAQPage', $types);
        $this->assertIsArray($article);
        $this->assertSame($title, $article['headline']);
        $this->assertSame('2026-11-04', $article['datePublished']);
        $this->assertSame('2026-11-04', $article['dateModified']);
        $this->assertIsArray($breadcrumb);
        $this->assertSame(
            [
                ['Startsida', 'https://klartfoto.se/'],
                ['Guider', 'https://klartfoto.se/guider'],
                ['Reklamation av flyttstädning', 'https://klartfoto.se/guider/reklamation-flyttstadning'],
            ],
            array_map(fn (array $crumb): array => [$crumb['name'], $crumb['item']], $breadcrumb['itemListElement']),
        );

        $articleNode = $xpath->query('//article[contains(concat(" ", normalize-space(@class), " "), " guide-article ")]')->item(0);
        $this->assertInstanceOf(DOMElement::class, $articleNode);
        $articleHtml = $document->saveHTML($articleNode);
        $this->assertIsString($articleHtml);
        $articleText = preg_replace('/\s+/u', ' ', $articleNode->textContent ?? '');
        $this->assertIsString($articleText);

        $this->assertStringContainsString('<a href="/guider/fotodokumentation-stadning">guiden om fotodokumentation vid städning</a>', $articleHtml);
        $this->assertStringContainsString('<a href="https://www.riksdagen.se/sv/dokument-och-lagar/dokument/svensk-forfattningssamling/konsumenttjanstlag-1985716_sfs-1985-716/" rel="noopener noreferrer">konsumenttjänstlagen</a>', $articleHtml);
        $this->assertStringContainsString('<a href="https://www.konsumentverket.se/varor-och-tjanster/problem-med-stadfirma/" rel="noopener noreferrer">Konsumentverket</a>', $articleHtml);
        $this->assertStringContainsString('<a href="https://arn.se/konsument/" rel="noopener noreferrer">ARN:s sida för konsumenter</a>', $articleHtml);
        $this->assertStringContainsString('<a href="/exempel-rapport">exempelrapporten</a>', $articleHtml);
        $this->assertStringContainsString('<a href="/for-stadforetag">sidan för städföretag</a>', $articleHtml);
        $this->assertStringContainsString('<a href="/register">Skapa ett konto</a>', $articleHtml);
        $this->assertStringContainsString('<a href="/kontakt">kontakta oss</a>', $articleHtml);
        $this->assertStringContainsString('<ol class="guide-ordered">', $articleHtml);
        $this->assertStringContainsString('Checklista: flyttstädning som håller vid en reklamation', $articleText);
        $this->assertStringContainsString('Ny efter-bild och uppdaterad rapport efter en omstädning', $articleText);
        $this->assertStringContainsString('Läs också', $articleText);
        $this->assertStringContainsString('<a href="/guider/fotodokumentation-stadning">Fotodokumentation vid städning med före- och efterbilder</a>', $articleHtml);
        $this->assertLessThan(
            strpos($articleHtml, 'href="/register"'),
            strpos($articleHtml, 'Ny efter-bild och uppdaterad rapport efter en omstädning'),
        );
        $this->assertDoesNotMatchRegularExpression('/\bAI\b/u', $articleText);
        $this->assertStringNotContainsString('Kiko', $html);
        $this->assertStringNotContainsString('guide-steps', $articleHtml);
        $this->assertStringNotContainsString('guide-faq', $articleHtml);
        $this->assertInternalLinksOmitTheExternalMark($html);
    }

    public function test_swedish_construction_cleaning_photo_guide_is_an_indexable_article(): void
    {
        app()->detectEnvironment(fn () => 'production');

        $html = $this->get('/guider/fotodokumentation-byggstadning')->assertOk()->getContent();
        $document = $this->htmlDocument($html);
        $xpath = new DOMXPath($document);
        $h1 = $xpath->query('//h1');
        $schema = $this->structuredData($html);
        $types = array_column($schema['@graph'], '@type');
        $article = collect($schema['@graph'])->firstWhere('@type', 'Article');
        $breadcrumb = collect($schema['@graph'])->firstWhere('@type', 'BreadcrumbList');
        $title = 'Fotodokumentation vid byggstädning: före- och efterbilder inför överlämning';
        $description = 'Så dokumenterar städfirman byggstädning med före- och efterbilder inför överlämning och slutbesiktning — vilka ytor, hur du delar rapporten och hur Klartfoto hjälper.';

        $this->assertNotFalse($h1);
        $this->assertSame(1, $h1->length);
        $this->assertInstanceOf(DOMElement::class, $h1->item(0));
        $this->assertSame($title, trim($h1->item(0)->textContent ?? ''));
        $this->assertStringContainsString('<html lang="sv">', $html);
        $this->assertStringContainsString('<title>'.$title.' | Klartfoto</title>', $html);
        $this->assertStringContainsString('name="description" content="'.$description.'"', $html);
        $this->assertStringContainsString('rel="canonical" href="https://klartfoto.se/guider/fotodokumentation-byggstadning"', $html);
        $this->assertStringContainsString('property="og:type" content="article"', $html);
        $this->assertStringContainsString('property="og:url" content="https://klartfoto.se/guider/fotodokumentation-byggstadning"', $html);
        $this->assertStringContainsString('property="og:image" content="https://klartfoto.se/images/guides/exempel-rapport.jpg?v='.config('klartfoto.demo_asset_version').'"', $html);
        $this->assertStringContainsString('property="article:published_time" content="2026-11-07"', $html);
        $this->assertStringContainsString('property="article:modified_time" content="2026-11-07"', $html);
        $this->assertStringContainsString('<time datetime="2026-11-07">Publicerad 7 november 2026</time>', $html);
        $this->assertStringContainsString('name="robots" content="index,follow,max-image-preview:large"', $html);
        $this->assertStringNotContainsString('rel="alternate"', $html);
        $this->assertContains('Article', $types);
        $this->assertContains('BreadcrumbList', $types);
        $this->assertNotContains('FAQPage', $types);
        $this->assertIsArray($article);
        $this->assertSame($title, $article['headline']);
        $this->assertSame('2026-11-07', $article['datePublished']);
        $this->assertSame('2026-11-07', $article['dateModified']);
        $this->assertIsArray($breadcrumb);
        $this->assertSame(
            [
                ['Startsida', 'https://klartfoto.se/'],
                ['Guider', 'https://klartfoto.se/guider'],
                ['Fotodokumentation vid byggstädning', 'https://klartfoto.se/guider/fotodokumentation-byggstadning'],
            ],
            array_map(fn (array $crumb): array => [$crumb['name'], $crumb['item']], $breadcrumb['itemListElement']),
        );

        $articleNode = $xpath->query('//article[contains(concat(" ", normalize-space(@class), " "), " guide-article ")]')->item(0);
        $this->assertInstanceOf(DOMElement::class, $articleNode);
        $articleHtml = $document->saveHTML($articleNode);
        $this->assertIsString($articleHtml);
        $articleText = preg_replace('/\s+/u', ' ', $articleNode->textContent ?? '');
        $this->assertIsString($articleText);

        $this->assertStringContainsString('<a href="/guider/fotodokumentation-stadning">guiden om fotodokumentation vid städning</a>', $articleHtml);
        $this->assertStringContainsString('<a href="/guider/fotodokumentation-renovering">guiden om fotodokumentation vid renovering</a>', $articleHtml);
        $this->assertStringContainsString('<a href="https://byggstad.nu/byggstadning-i-nyproduktion-krav-ansvar-slutbesiktning/" rel="noopener noreferrer">Byggstad.nu</a>', $articleHtml);
        $this->assertStringContainsString('<a href="https://cicceorinas.se/byggstad-sa-lamnar-du-arbetsplatsen-ren-och-saker/" rel="noopener noreferrer">Cicceorinas</a>', $articleHtml);
        $this->assertStringContainsString('<a href="/exempel-rapport">exempelrapporten</a>', $articleHtml);
        $this->assertStringContainsString('<a href="/for-stadforetag">sidan för städföretag</a>', $articleHtml);
        $this->assertStringContainsString('<a href="/register">Skapa ett konto</a>', $articleHtml);
        $this->assertStringContainsString('<a href="/kontakt">kontakta oss</a>', $articleHtml);
        $this->assertStringContainsString('images/guides/exempel-rapport.jpg?v='.config('klartfoto.demo_asset_version'), $html);
        $this->assertStringContainsString('Checklista: byggstädning med bilder som håller vid överlämning', $articleText);
        $this->assertStringContainsString('Nya efter-bilder och uppdaterad rapport efter en komplettering', $articleText);
        $this->assertStringContainsString('Läs också', $articleText);
        $this->assertStringContainsString('<a href="/guider/reklamation-flyttstadning">Reklamation av flyttstädning: så bemöter städfirman den med bilder</a>', $articleHtml);
        $this->assertLessThan(
            strpos($articleHtml, 'href="/register"'),
            strpos($articleHtml, 'Nya efter-bilder och uppdaterad rapport efter en komplettering'),
        );
        $this->assertDoesNotMatchRegularExpression('/\bAI\b/u', $articleText);
        $this->assertStringNotContainsString('Kiko', $html);
        $this->assertStringNotContainsString('guide-steps', $articleHtml);
        $this->assertStringNotContainsString('guide-faq', $articleHtml);
        $this->assertInternalLinksOmitTheExternalMark($html);
    }

    public function test_swedish_stairwell_cleaning_photo_guide_is_an_indexable_article(): void
    {
        app()->detectEnvironment(fn () => 'production');

        $html = $this->get('/guider/fotodokumentation-trappstadning')->assertOk()->getContent();
        $document = $this->htmlDocument($html);
        $xpath = new DOMXPath($document);
        $h1 = $xpath->query('//h1');
        $schema = $this->structuredData($html);
        $types = array_column($schema['@graph'], '@type');
        $article = collect($schema['@graph'])->firstWhere('@type', 'Article');
        $breadcrumb = collect($schema['@graph'])->firstWhere('@type', 'BreadcrumbList');
        $title = 'Trappstädning i BRF: fotorapport som visar styrelsen att det är gjort';
        $description = 'Så visar städfirman styrelsen i en BRF att trappstädningen är gjord — före- och efterbilder per uppgång, avvikelser med bild och en rapport via länk i stället för städpärm.';

        $this->assertNotFalse($h1);
        $this->assertSame(1, $h1->length);
        $this->assertInstanceOf(DOMElement::class, $h1->item(0));
        $this->assertSame($title, trim($h1->item(0)->textContent ?? ''));
        $this->assertStringContainsString('<html lang="sv">', $html);
        $this->assertStringContainsString('<title>'.$title.' | Klartfoto</title>', $html);
        $this->assertStringContainsString('name="description" content="'.$description.'"', $html);
        $this->assertStringContainsString('rel="canonical" href="https://klartfoto.se/guider/fotodokumentation-trappstadning"', $html);
        $this->assertStringContainsString('property="og:type" content="article"', $html);
        $this->assertStringContainsString('property="og:url" content="https://klartfoto.se/guider/fotodokumentation-trappstadning"', $html);
        $this->assertStringContainsString('property="og:image" content="https://klartfoto.se/images/guides/exempel-rapport.jpg?v='.config('klartfoto.demo_asset_version').'"', $html);
        $this->assertStringContainsString('property="article:published_time" content="2026-11-11"', $html);
        $this->assertStringContainsString('property="article:modified_time" content="2026-11-11"', $html);
        $this->assertStringContainsString('<time datetime="2026-11-11">Publicerad 11 november 2026</time>', $html);
        $this->assertStringContainsString('name="robots" content="index,follow,max-image-preview:large"', $html);
        $this->assertStringNotContainsString('rel="alternate"', $html);
        $this->assertContains('Article', $types);
        $this->assertContains('BreadcrumbList', $types);
        $this->assertNotContains('FAQPage', $types);
        $this->assertIsArray($article);
        $this->assertSame($title, $article['headline']);
        $this->assertSame('2026-11-11', $article['datePublished']);
        $this->assertSame('2026-11-11', $article['dateModified']);
        $this->assertIsArray($breadcrumb);
        $this->assertSame(
            [
                ['Startsida', 'https://klartfoto.se/'],
                ['Guider', 'https://klartfoto.se/guider'],
                ['Trappstädning i BRF', 'https://klartfoto.se/guider/fotodokumentation-trappstadning'],
            ],
            array_map(fn (array $crumb): array => [$crumb['name'], $crumb['item']], $breadcrumb['itemListElement']),
        );

        $articleNode = $xpath->query('//article[contains(concat(" ", normalize-space(@class), " "), " guide-article ")]')->item(0);
        $this->assertInstanceOf(DOMElement::class, $articleNode);
        $articleHtml = $document->saveHTML($articleNode);
        $this->assertIsString($articleHtml);
        $articleText = preg_replace('/\s+/u', ' ', $articleNode->textContent ?? '');
        $this->assertIsString($articleText);

        $this->assertStringContainsString('<a href="/guider/fotodokumentation-stadning">guiden om fotodokumentation vid städning</a>', $articleHtml);
        $this->assertStringContainsString('<a href="https://www.optivantafacility.se/tips/trappstadning-brf-vad-ingar-avtal/" rel="noopener noreferrer">Optivanta</a>', $articleHtml);
        $this->assertStringContainsString('<a href="https://sweepit.se/trappstadning" rel="noopener noreferrer">Sweepit</a>', $articleHtml);
        $this->assertStringContainsString('<a href="/exempel-rapport">exempelrapporten</a>', $articleHtml);
        $this->assertStringContainsString('<a href="/for-stadforetag">sidan för städföretag</a>', $articleHtml);
        $this->assertStringContainsString('<a href="/register">Skapa ett konto</a>', $articleHtml);
        $this->assertStringContainsString('<a href="/kontakt">kontakta oss</a>', $articleHtml);
        $this->assertStringContainsString('images/guides/exempel-rapport.jpg?v='.config('klartfoto.demo_asset_version'), $html);
        $this->assertStringContainsString('Checklista: trappstädning som går att visa för styrelsen', $articleText);
        $this->assertStringContainsString('Rapporterna sparade inför den årliga genomgången', $articleText);
        $this->assertStringContainsString('Läs också', $articleText);
        $this->assertStringContainsString('<a href="/guider/fotodokumentation-byggstadning">Fotodokumentation vid byggstädning: före- och efterbilder inför överlämning</a>', $articleHtml);
        $this->assertStringContainsString('<a href="/guider/reklamation-flyttstadning">Reklamation av flyttstädning: så bemöter städfirman den med bilder</a>', $articleHtml);
        $this->assertLessThan(
            strpos($articleHtml, 'href="/register"'),
            strpos($articleHtml, 'Rapporterna sparade inför den årliga genomgången'),
        );
        $this->assertDoesNotMatchRegularExpression('/\bAI\b/u', $articleText);
        $this->assertStringNotContainsString('Kiko', $html);
        $this->assertStringNotContainsString('guide-steps', $articleHtml);
        $this->assertStringNotContainsString('guide-faq', $articleHtml);
        $this->assertInternalLinksOmitTheExternalMark($html);
    }

    public function test_swedish_renovation_additional_work_guide_is_an_indexable_article(): void
    {
        app()->detectEnvironment(fn () => 'production');

        $html = $this->get('/guider/tillaggsarbete-renovering')->assertOk()->getContent();
        $document = $this->htmlDocument($html);
        $xpath = new DOMXPath($document);
        $h1 = $xpath->query('//h1');
        $schema = $this->structuredData($html);
        $types = array_column($schema['@graph'], '@type');
        $article = collect($schema['@graph'])->firstWhere('@type', 'Article');
        $breadcrumb = collect($schema['@graph'])->firstWhere('@type', 'BreadcrumbList');
        $title = 'Tilläggsarbete vid renovering: dokumentera med bild innan du bygger vidare';
        $description = 'När renoveringen visar mer än offerten: så dokumenterar hantverkaren tilläggsarbete med bild, kommentar och kundens skriftliga besked innan arbetet görs.';

        $this->assertNotFalse($h1);
        $this->assertSame(1, $h1->length);
        $this->assertInstanceOf(DOMElement::class, $h1->item(0));
        $this->assertSame($title, trim($h1->item(0)->textContent ?? ''));
        $this->assertStringContainsString('<html lang="sv">', $html);
        $this->assertStringContainsString('<title>'.$title.' | Klartfoto</title>', $html);
        $this->assertStringContainsString('name="description" content="'.$description.'"', $html);
        $this->assertStringContainsString('rel="canonical" href="https://klartfoto.se/guider/tillaggsarbete-renovering"', $html);
        $this->assertStringContainsString('property="og:type" content="article"', $html);
        $this->assertStringContainsString('property="og:url" content="https://klartfoto.se/guider/tillaggsarbete-renovering"', $html);
        $this->assertStringContainsString('property="og:image" content="https://klartfoto.se/images/guides/exempel-rapport.jpg?v='.config('klartfoto.demo_asset_version').'"', $html);
        $this->assertStringContainsString('property="article:published_time" content="2026-11-15"', $html);
        $this->assertStringContainsString('property="article:modified_time" content="2026-11-15"', $html);
        $this->assertStringContainsString('<time datetime="2026-11-15">Publicerad 15 november 2026</time>', $html);
        $this->assertStringContainsString('name="robots" content="index,follow,max-image-preview:large"', $html);
        $this->assertStringNotContainsString('rel="alternate"', $html);
        $this->assertContains('Article', $types);
        $this->assertContains('BreadcrumbList', $types);
        $this->assertNotContains('FAQPage', $types);
        $this->assertIsArray($article);
        $this->assertSame($title, $article['headline']);
        $this->assertSame('2026-11-15', $article['datePublished']);
        $this->assertSame('2026-11-15', $article['dateModified']);
        $this->assertIsArray($breadcrumb);
        $this->assertSame(
            [
                ['Startsida', 'https://klartfoto.se/'],
                ['Guider', 'https://klartfoto.se/guider'],
                ['Tilläggsarbete vid renovering', 'https://klartfoto.se/guider/tillaggsarbete-renovering'],
            ],
            array_map(fn (array $crumb): array => [$crumb['name'], $crumb['item']], $breadcrumb['itemListElement']),
        );

        $articleNode = $xpath->query('//article[contains(concat(" ", normalize-space(@class), " "), " guide-article ")]')->item(0);
        $this->assertInstanceOf(DOMElement::class, $articleNode);
        $articleHtml = $document->saveHTML($articleNode);
        $this->assertIsString($articleHtml);
        $articleText = preg_replace('/\s+/u', ' ', $articleNode->textContent ?? '');
        $this->assertIsString($articleText);

        $this->assertStringContainsString('<a href="/guider/fotodokumentation-renovering">guiden om fotodokumentation vid renovering</a>', $articleHtml);
        $this->assertStringContainsString('<a href="https://www.riksdagen.se/sv/dokument-och-lagar/dokument/svensk-forfattningssamling/konsumenttjanstlag-1985716_sfs-1985-716/" rel="noopener noreferrer">konsumenttjänstlagen</a>', $articleHtml);
        $this->assertStringContainsString('<a href="https://publikationer.konsumentverket.se/downloads/andringar-och-tillaggsarbeten/486/view" rel="noopener noreferrer">Ändringar och tilläggsarbeten</a>', $articleHtml);
        $this->assertStringContainsString('<a href="/exempel-rapport">exempelrapporten</a>', $articleHtml);
        $this->assertStringContainsString('<a href="/guider">Alla guider</a>', $articleHtml);
        $this->assertStringContainsString('<a href="/register">Skapa ett konto</a>', $articleHtml);
        $this->assertStringContainsString('<a href="/kontakt">kontakta oss</a>', $articleHtml);
        $this->assertStringContainsString('images/guides/exempel-rapport.jpg?v='.config('klartfoto.demo_asset_version'), $html);
        $this->assertStringContainsString('Checklista: tilläggsarbete vid renovering', $articleText);
        $this->assertStringContainsString('Tilläggsarbetet med samma namn i rapporten och på fakturan', $articleText);
        $this->assertStringContainsString('Läs också', $articleText);
        $this->assertLessThan(
            strpos($articleHtml, 'href="/register"'),
            strpos($articleHtml, 'Tilläggsarbetet med samma namn i rapporten och på fakturan'),
        );
        $this->assertDoesNotMatchRegularExpression('/\bAI\b/u', $articleText);
        $this->assertStringNotContainsString('Kiko', $html);
        $this->assertStringNotContainsString('guide-steps', $articleHtml);
        $this->assertStringNotContainsString('guide-faq', $articleHtml);
        $this->assertInternalLinksOmitTheExternalMark($html);

        $renovationHtml = $this->get('/guider/fotodokumentation-renovering')->assertOk()->getContent();
        $this->assertStringContainsString('<a href="/guider/tillaggsarbete-renovering">Tilläggsarbete vid renovering: dokumentera med bild innan du bygger vidare</a>', $renovationHtml);
    }

    public function test_swedish_construction_photo_guide_is_an_indexable_article(): void
    {
        app()->detectEnvironment(fn () => 'production');

        $html = $this->get('/guider/fotodokumentation-bygg')->assertOk()->getContent();
        $document = $this->htmlDocument($html);
        $xpath = new DOMXPath($document);
        $h1 = $xpath->query('//h1');
        $schema = $this->structuredData($html);
        $types = array_column($schema['@graph'], '@type');
        $article = collect($schema['@graph'])->firstWhere('@type', 'Article');
        $title = 'Fotodokumentation bygg: dolda arbeten och egenkontroll';
        $heading = 'Fotodokumentation i byggprojekt: dolda arbeten, egenkontroll och överlämning';
        $description = 'Fotodokumentation på byggarbetsplatsen: vilka moment du fotograferar innan de täcks, hur bilderna stöder egenkontrollen och vad du lämnar över.';
        $boverketDesign = 'https://www.boverket.se/sv/PBL-kunskapsbanken/lov--byggande/byggprocessen/kontrollplan/kontrollplanens-utformning/';
        $boverketContent = 'https://www.boverket.se/sv/PBL-kunskapsbanken/lov--byggande/byggprocessen/kontrollplan/kontrollplanens-innehall/';
        $law = 'https://www.riksdagen.se/sv/dokument-och-lagar/dokument/svensk-forfattningssamling/konsumenttjanstlag-1985716_sfs-1985-716/';

        $this->assertNotFalse($h1);
        $this->assertSame(1, $h1->length);
        $this->assertInstanceOf(DOMElement::class, $h1->item(0));
        $this->assertSame($heading, trim($h1->item(0)->textContent ?? ''));
        $this->assertStringContainsString('Fotodokumentation', $heading);
        $this->assertStringContainsString('<title>'.$title.' | Klartfoto</title>', $html);
        $this->assertGreaterThanOrEqual(140, mb_strlen($description));
        $this->assertLessThanOrEqual(160, mb_strlen($description));
        $this->assertStringContainsString('name="description" content="'.$description.'"', $html);
        $this->assertStringContainsString('rel="canonical" href="https://klartfoto.se/guider/fotodokumentation-bygg"', $html);
        $this->assertStringContainsString('property="og:type" content="article"', $html);
        $this->assertStringContainsString('property="article:published_time" content="2026-11-24"', $html);
        $this->assertStringContainsString('<time datetime="2026-11-24">Publicerad 24 november 2026</time>', $html);
        $this->assertStringContainsString('<time datetime="2026-12-08">Uppdaterad 8 december 2026</time>', $html);
        $this->assertStringContainsString('name="robots" content="index,follow,max-image-preview:large"', $html);
        $this->assertContains('Article', $types);
        $this->assertContains('BreadcrumbList', $types);
        $this->assertNotContains('FAQPage', $types);
        $this->assertIsArray($article);
        $this->assertSame('2026-12-08', $article['dateModified']);

        $articleNode = $xpath->query('//article[contains(concat(" ", normalize-space(@class), " "), " guide-article ")]')->item(0);
        $this->assertInstanceOf(DOMElement::class, $articleNode);
        $articleHtml = $document->saveHTML($articleNode);
        $this->assertIsString($articleHtml);
        $articleText = preg_replace('/\s+/u', ' ', $articleNode->textContent ?? '');
        $this->assertIsString($articleText);

        $this->assertStringContainsString('<a href="'.$boverketDesign.'" rel="noopener noreferrer">kontrollplanens utformning</a>', $articleHtml);
        $this->assertStringContainsString('<a href="'.$boverketContent.'" rel="noopener noreferrer">kontrollplanens innehåll</a>', $articleHtml);
        $this->assertStringContainsString('<a href="'.$law.'" rel="noopener noreferrer">konsumenttjänstlagen</a>', $articleHtml);
        $this->assertStringContainsString('<a href="'.$boverketDesign.'" rel="noopener noreferrer">Boverket – Kontrollplanens utformning</a>', $articleHtml);
        $this->assertStringContainsString('<a href="'.$boverketContent.'" rel="noopener noreferrer">Boverket – Kontrollplanens innehåll</a>', $articleHtml);
        $this->assertStringContainsString('<a href="'.$law.'" rel="noopener noreferrer">Konsumenttjänstlag (1985:716), riksdagen.se</a>', $articleHtml);
        $this->assertStringContainsString('<a href="/guider/fotodokumentation-renovering">guiden om fotodokumentation vid renovering</a>', $articleHtml);
        $this->assertStringContainsString('<a href="/guider/tillaggsarbete-renovering">guiden om tilläggsarbete vid renovering</a>', $articleHtml);
        $this->assertStringContainsString('<a href="/exempel-rapport">exempelrapporten</a>', $articleHtml);
        $this->assertStringContainsString('<a href="/guider">Alla guider</a>', $articleHtml);
        $this->assertStringContainsString('<a href="/register">Skapa ett konto</a>', $articleHtml);
        $this->assertStringContainsString('<a href="/kontakt">kontakta oss</a>', $articleHtml);
        $this->assertStringContainsString('<ol class="guide-ordered">', $articleHtml);
        $this->assertStringContainsString('Checklista: fotodokumentation i byggprojekt', $articleText);
        $this->assertStringContainsString('<p class="guide-inline-cta guide-intro-cta">', $articleHtml);
        $this->assertStringContainsString('<a class="button button-lime" href="/register">Kom igång gratis</a>', $articleHtml);
        $this->assertLessThan(
            strpos($articleHtml, '<h2'),
            strpos($articleHtml, 'guide-intro-cta'),
        );
        $this->assertStringContainsString('datum, gärna klockslag', $articleText);
        $this->assertStringContainsString('Källor:', $articleText);
        $this->assertLessThan(
            strpos($articleHtml, 'class="guide-sources"'),
            strpos($articleHtml, 'href="/register"'),
        );
        $this->assertStringNotContainsString('Historia zmian', $articleText);
        $this->assertDoesNotMatchRegularExpression('/\bAI\b/u', $articleText);
        $this->assertStringNotContainsString('Kiko', $html);
        $this->assertStringNotContainsString('guide-faq', $articleHtml);
        $this->assertInternalLinksOmitTheExternalMark($html);

        $this->assertStringNotContainsString('AI-', $html);

        $this->get('/guider/fotodokumentation-renovering')->assertOk()
            ->assertSee('<a href="/guider/fotodokumentation-bygg">'.$heading.'</a>', false)
            ->assertSee('<a href="/guider/fotodokumentation-bygg">fotodokumentation i byggprojekt</a>', false)
            ->assertDontSee('AI-', false);
        $this->get('/guider/fotodokumentation-byggstadning')->assertOk()
            ->assertSee('<a href="/guider/fotodokumentation-bygg">fotodokumentation i byggprojekt</a>', false)
            ->assertDontSee('AI-', false);
        $this->get('/guider/tillaggsarbete-renovering')->assertOk()
            ->assertSee('<a href="/guider/fotodokumentation-bygg">'.$heading.'</a>', false);
        $this->get('/guider/fotodokumentation-trappstadning')->assertOk()->assertDontSee('guide-sources', false);
    }

    public function test_guide_index_lists_the_rental_renovation_and_cleaning_photo_articles(): void
    {
        $html = $this->get('/guider')->assertOk()->getContent();
        $xpath = new DOMXPath($this->htmlDocument($html));
        $h1 = $xpath->query('//h1');

        $this->assertNotFalse($h1);
        $this->assertSame(1, $h1->length);
        $this->assertInstanceOf(DOMElement::class, $h1->item(0));
        $this->assertSame('Guider', trim($h1->item(0)->textContent ?? ''));
        $this->assertStringContainsString('<html lang="sv">', $html);
        $this->assertStringContainsString('<title>Guider för städföretag och hantverkare | Klartfoto</title>', $html);
        $this->assertStringContainsString('name="description" content="Praktiska guider för städföretag och hantverkare om fotodokumentation, före- och efterbilder och rapporter att dela med kunden."', $html);
        $this->assertStringContainsString('rel="canonical" href="https://klartfoto.se/guider"', $html);
        $this->assertStringContainsString('property="og:type" content="website"', $html);
        $this->assertStringContainsString('>Startsida</a>', $html);
        $this->assertStringContainsString('href="/exempel-rapport"', $html);
        $this->assertStringContainsString('Se exempelrapporten', $html);
        $this->assertStringContainsString('href="/guider/fotodokumentation-stadning"', $html);
        $this->assertStringContainsString('Fotodokumentation vid städning med före- och efterbilder', $html);
        $this->assertStringContainsString('href="/guider/fotodokumentation-renovering"', $html);
        $this->assertStringContainsString('Fotodokumentation vid renovering – före- och efterbilder till kunden', $html);
        $this->assertStringContainsString('<time datetime="2026-10-29">Publicerad 29 oktober 2026</time>', $html);
        $this->assertStringContainsString('href="/guider/fotodokumentation-uthyrning"', $html);
        $this->assertStringContainsString('Fotodokumentation mellan gäster: visa värden att bostaden är klar', $html);
        $this->assertStringContainsString('<time datetime="2026-11-01">Publicerad 1 november 2026</time>', $html);
        $this->assertStringContainsString('href="/guider/reklamation-flyttstadning"', $html);
        $this->assertStringContainsString('Reklamation av flyttstädning: så bemöter städfirman den med bilder', $html);
        $this->assertStringContainsString('<time datetime="2026-11-04">Publicerad 4 november 2026</time>', $html);
        $this->assertStringContainsString('href="/guider/fotodokumentation-byggstadning"', $html);
        $this->assertStringContainsString('Fotodokumentation vid byggstädning: före- och efterbilder inför överlämning', $html);
        $this->assertStringContainsString('<time datetime="2026-11-07">Publicerad 7 november 2026</time>', $html);
        $this->assertStringContainsString('href="/guider/fotodokumentation-bygg"', $html);
        $this->assertStringContainsString('Fotodokumentation i byggprojekt: dolda arbeten, egenkontroll och överlämning', $html);
        $this->assertStringContainsString('<time datetime="2026-11-24">Publicerad 24 november 2026</time>', $html);
        $this->assertLessThan(
            strpos($html, 'href="/guider/tillaggsarbete-renovering"'),
            strpos($html, 'href="/guider/fotodokumentation-bygg"'),
        );
        $this->assertStringContainsString('href="/guider/tillaggsarbete-renovering"', $html);
        $this->assertStringContainsString('Tilläggsarbete vid renovering: dokumentera med bild innan du bygger vidare', $html);
        $this->assertStringContainsString('<time datetime="2026-11-15">Publicerad 15 november 2026</time>', $html);
        $this->assertLessThan(
            strpos($html, 'href="/guider/fotodokumentation-trappstadning"'),
            strpos($html, 'href="/guider/tillaggsarbete-renovering"'),
        );
        $this->assertStringContainsString('href="/guider/fotodokumentation-trappstadning"', $html);
        $this->assertStringContainsString('Trappstädning i BRF: fotorapport som visar styrelsen att det är gjort', $html);
        $this->assertStringContainsString('<time datetime="2026-11-11">Publicerad 11 november 2026</time>', $html);
        $this->assertLessThan(
            strpos($html, 'href="/guider/fotodokumentation-byggstadning"'),
            strpos($html, 'href="/guider/fotodokumentation-trappstadning"'),
        );
        $this->assertLessThan(
            strpos($html, 'href="/guider/reklamation-flyttstadning"'),
            strpos($html, 'href="/guider/fotodokumentation-byggstadning"'),
        );
        $this->assertLessThan(
            strpos($html, 'href="/guider/fotodokumentation-uthyrning"'),
            strpos($html, 'href="/guider/reklamation-flyttstadning"'),
        );
        $this->assertLessThan(
            strpos($html, 'href="/guider/fotodokumentation-renovering"'),
            strpos($html, 'href="/guider/fotodokumentation-uthyrning"'),
        );
        $this->assertLessThan(
            strpos($html, 'href="/guider/fotodokumentation-stadning"'),
            strpos($html, 'href="/guider/fotodokumentation-renovering"'),
        );

        $this->get('/guider/saknas')->assertNotFound();
        $this->get('/en/guider')->assertNotFound();
    }

    public function test_marketing_calls_to_action_open_registration_without_an_arrow(): void
    {
        foreach (['/', '/guider', '/guider/fotodokumentation-stadning', '/guider/fotodokumentation-renovering', '/guider/fotodokumentation-uthyrning', '/guider/reklamation-flyttstadning', '/guider/fotodokumentation-byggstadning', '/guider/fotodokumentation-trappstadning', '/guider/tillaggsarbete-renovering', '/guider/fotodokumentation-bygg', '/for-stadforetag', '/for-hantverkare', '/for-uthyrare', '/exempel-rapport'] as $path) {
            $html = $this->get($path)->assertOk()->getContent();

            $this->assertStringContainsString('class="mobile-menu-signup" href="/register"', $html);
            $this->assertStringContainsString('class="button button-small button-lime" href="/register"', $html);
            $this->assertStringContainsString('class="footer-cta" href="/register"', $html);
            $this->assertStringContainsString('Kom igång gratis', $html);
            $this->assertStringNotContainsString('Anmäl intresse', $html);
            $this->assertInternalLinksOmitTheExternalMark($html);
        }

        $home = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('id="signup"', $home);
        $this->assertStringContainsString('class="button button-lime" href="/register">Kom igång gratis</a>', $home);
        $this->assertStringNotContainsString('<form class="signup-form"', $home);
    }

    public function test_swedish_cleaning_page_and_footer_link_to_the_photo_guide(): void
    {
        $this->get('/for-stadforetag')->assertOk()
            ->assertSee('href="/guider/fotodokumentation-stadning"', false)
            ->assertSee('Läs guiden om fotodokumentation vid städning', false)
            ->assertSee('<a class="text-link" href="/guider/reklamation-flyttstadning">Läs guiden om reklamation av flyttstädning</a>', false)
            ->assertSee('<a class="text-link" href="/guider/fotodokumentation-byggstadning">Läs guiden om fotodokumentation vid byggstädning</a>', false)
            ->assertSee('<a class="text-link" href="/guider/fotodokumentation-trappstadning">Läs guiden om trappstädning i BRF</a>', false)
            ->assertSee('>Guider</a>', false);

        $this->get('/')->assertOk()->assertSee('>Guider</a>', false);
        $this->get('/en/for-cleaning-companies')->assertOk()->assertDontSee('/guider', false);
        $this->get('/en')->assertOk()->assertDontSee('>Guider</a>', false);
    }

    public function test_swedish_contractor_page_links_to_the_renovation_photo_guide(): void
    {
        $this->get('/for-hantverkare')->assertOk()
            ->assertSee('<a class="text-link" href="/guider/fotodokumentation-renovering">Läs guiden om fotodokumentation vid renovering</a>', false)
            ->assertSee('<a class="text-link" href="/guider/tillaggsarbete-renovering">Läs guiden om tilläggsarbete vid renovering</a>', false)
            ->assertSee('<a class="text-link" href="/guider/fotodokumentation-bygg">Läs guiden om fotodokumentation i byggprojekt</a>', false)
            ->assertSee('Fotodokumentation bygg: från dolda arbeten till överlämning', false)
            ->assertDontSee('AI-', false)
            ->assertDontSee('href="/guider/fotodokumentation-stadning"', false);

        $this->get('/for-stadforetag')->assertOk()->assertDontSee('href="/guider/fotodokumentation-renovering"', false);
        $this->get('/en/for-contractors')->assertOk()->assertDontSee('/guider', false);
        $this->get('/pl/dla-ekip-remontowych')->assertOk()->assertDontSee('/guider', false);
    }

    public function test_swedish_rental_page_links_to_the_rental_photo_guide(): void
    {
        $this->get('/for-uthyrare')->assertOk()
            ->assertSee('<a class="text-link" href="/guider/fotodokumentation-uthyrning">Läs guiden om fotodokumentation mellan gäster</a>', false);

        $this->get('/for-hantverkare')->assertOk()->assertDontSee('href="/guider/fotodokumentation-uthyrning"', false);
        $this->get('/en/for-rental-managers')->assertOk()->assertDontSee('/guider', false);
    }

    public function test_homepage_video_object_uses_the_swedish_thumbnail_and_keeps_the_page_schema(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        preg_match_all('/<script type="application\/ld\+json">(.*?)<\/script>/s', $html, $matches);
        $documents = array_map(function (string $json): array {
            $decoded = json_decode($json, true);
            $this->assertIsArray($decoded);

            return $decoded;
        }, $matches[1]);
        $video = collect($documents)->firstWhere('@type', 'VideoObject');
        $pageSchema = collect($documents)->first(fn (array $document): bool => array_key_exists('@graph', $document));

        $this->assertIsArray($pageSchema);
        $this->assertIsArray($video);
        $this->assertSame('https://schema.org', $video['@context']);
        $this->assertSame('Ett uppdrag. Från början till rapport.', $video['name']);
        $this->assertSame('Se hur du lägger till ett uppdrag, laddar upp bilder och delar rapporten med kunden.', $video['description']);
        $this->assertSame(url('/images/video-miniatura.jpg'), $video['thumbnailUrl']);
        $this->assertSame('2026-10-16T14:48:02+02:00', $video['uploadDate']);
        $this->assertSame('PT1M', $video['duration']);
        $this->assertSame('https://iframe.mediadelivery.net/embed/781538/b62dea40-8f45-42cd-a9df-1d770297f50f', $video['embedUrl']);
        $this->assertSame('sv', $video['inLanguage']);
        $this->assertArrayNotHasKey('contentUrl', $video);
        $this->assertSame(1, substr_count($html, 'property="og:image"'));
        $this->assertStringContainsString('property="og:image" content="'.url('/images/video-miniatura.jpg').'"', $html);

        $image = getimagesize(public_path('images/video-miniatura.jpg'));
        $this->assertIsArray($image);
        $this->assertSame(1280, $image[0]);
        $this->assertSame(720, $image[1]);
        $this->assertSame('image/jpeg', $image['mime']);
    }

    /**
     * @return array<string, mixed>
     */
    private function structuredData(string $html): array
    {
        $this->assertSame(1, preg_match('/<script type="application\/ld\+json">(.*?)<\/script>/s', $html, $matches));

        $decoded = json_decode(html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5), true);

        $this->assertIsArray($decoded);

        return $decoded;
    }

    private function assertInternalLinksOmitTheExternalMark(string $html): void
    {
        $anchors = (new DOMXPath($this->htmlDocument($html)))->query('//a[@href]');
        $this->assertNotFalse($anchors);

        foreach ($anchors as $anchor) {
            $this->assertInstanceOf(DOMElement::class, $anchor);
            $href = $anchor->getAttribute('href');

            if (preg_match('#^(https?:)?//#', $href) === 1 || str_starts_with($href, 'mailto:') || str_starts_with($href, 'tel:')) {
                continue;
            }

            $this->assertStringNotContainsString('↗', $anchor->textContent ?? '', $href);
        }
    }

    private function htmlDocument(string $html): DOMDocument
    {
        $previous = libxml_use_internal_errors(true);
        $document = new DOMDocument;
        $document->loadHTML($html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $document;
    }
}
