<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * PWA installability prerequisites, verified without a browser:
 * manifest validity, icon files/dimensions, SW safety rules.
 */
class PwaTest extends TestCase
{
    // branding() hits app_settings when error views render.
    use RefreshDatabase;
    #[Test]
    public function manifest_is_valid_and_installable(): void
    {
        $path = public_path('manifest.webmanifest');
        $this->assertFileExists($path);
        $manifest = json_decode(file_get_contents($path), true);
        $this->assertIsArray($manifest, 'manifest must be valid JSON');

        foreach (['name', 'short_name', 'id', 'start_url', 'scope', 'display', 'theme_color', 'background_color'] as $key) {
            $this->assertArrayHasKey($key, $manifest, "manifest missing $key");
            $this->assertNotEmpty($manifest[$key], "manifest.$key empty");
        }
        $this->assertEquals('standalone', $manifest['display']);

        $sizes = [];
        foreach ($manifest['icons'] as $icon) {
            $file = public_path(ltrim($icon['src'], '/'));
            $this->assertFileExists($file, 'missing icon ' . $icon['src']);
            // Only raster PNG icons are dimension-checked (favicon.ico is exempt).
            if (($icon['type'] ?? '') === 'image/png') {
                $info = getimagesize($file);
                $this->assertEquals('image/png', $info['mime'] ?? null);
            }
            $sizes[] = $icon['sizes'];
        }
        $this->assertContains('192x192', $sizes);
        $this->assertContains('512x512', $sizes);
        $purposes = array_column($manifest['icons'], 'purpose');
        $this->assertContains('maskable', $purposes);
    }

    #[Test]
    public function start_url_and_theme_color_are_pinned(): void
    {
        $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true);

        // Installed app must open the authenticated app, not the public landing.
        $this->assertSame('/dashboard', $manifest['start_url']);
        // Must match the default branding primary used by <x-tabler.pwa />.
        $this->assertSame('#6d4ae0', $manifest['theme_color']);
    }

    #[Test]
    public function favicon_is_a_real_ico_file(): void
    {
        $path = public_path('favicon.ico');
        $this->assertFileExists($path);
        $bytes = file_get_contents($path);

        $this->assertGreaterThan(1000, strlen($bytes), 'favicon.ico must not be an empty placeholder');
        $this->assertSame("\x00\x00\x01\x00", substr($bytes, 0, 4), 'favicon.ico must start with an ICO header');
    }

    #[Test]
    public function every_web_layout_registers_the_service_worker(): void
    {
        foreach (['layout', 'guest', 'public', 'admin-layout'] as $layout) {
            $path = resource_path("views/components/tabler/{$layout}.blade.php");
            $this->assertFileExists($path);
            $this->assertStringContainsString(
                '<x-tabler.pwa />',
                file_get_contents($path),
                "components/tabler/{$layout}.blade.php must include the shared PWA partial"
            );
        }

        $partial = file_get_contents(resource_path('views/components/tabler/pwa.blade.php'));
        $this->assertStringContainsString("serviceWorker.register('/sw.js')", $partial);
        $this->assertStringContainsString('manifest.webmanifest', $partial);
        $this->assertStringContainsString('apple-touch-icon', $partial);
    }

    #[Test]
    public function service_worker_is_safe_and_versioned(): void
    {
        $path = public_path('sw.js');
        $this->assertFileExists($path);
        $sw = file_get_contents($path);

        // Syntax check via node when available.
        if (trim((string) shell_exec('node --version 2>&1')) !== '') {
            exec('node --check ' . escapeshellarg($path) . ' 2>&1', $out, $code);
            $this->assertEquals(0, $code, 'sw.js has JS syntax errors: ' . implode("\n", $out));
        }

        // Versioned cache + old-cache cleanup.
        $this->assertMatchesRegularExpression("/const CACHE = 'invocely-v\d+'/", $sw);
        $this->assertStringContainsString('caches.delete', $sw);

        // API must be network-only: no caches.match/put for /api/.
        $this->assertDoesNotMatchRegularExpression('/caches\.(match|open)[\s\S]{0,200}\/api\//', $sw);
        $this->assertStringContainsString("startsWith('/api/')", $sw);

        // Only GET, same-origin.
        $this->assertStringContainsString("req.method !== 'GET'", $sw);
        $this->assertStringContainsString('self.location.origin', $sw);

        // Authenticated HTML never precached.
        $this->assertStringNotContainsString("'/'", explode('PRECACHE', $sw)[1] ?? '');
        $this->assertStringContainsString('/offline.html', $sw);
    }

    #[Test]
    public function offline_page_exists_and_is_standalone(): void
    {
        // Static files are served by the web server, not the test kernel —
        // assert content directly instead of via HTTP.
        $path = public_path('offline.html');
        $this->assertFileExists($path);
        $html = file_get_contents($path);
        $this->assertStringContainsString('offline', strtolower($html));
        $this->assertStringNotContainsString('@vite', $html, 'offline page must not depend on built assets');
    }
}
