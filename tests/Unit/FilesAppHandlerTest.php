<?php

declare(strict_types=1);

namespace Semitexa\Files\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Semitexa\Authorization\Attribute\AsProtectedPayload;
use Semitexa\Core\Http\Response\ResourceResponse;
use Semitexa\Core\Tool\AsApp;
use Semitexa\Files\Application\Handler\PayloadHandler\FilesAppHandler;
use Semitexa\Files\Application\Payload\Request\FilesAppPayload;
use Semitexa\Files\Application\Service\FilesSkill;
use Semitexa\Os\Application\Service\OsAppHead;
use Semitexa\Os\Domain\Contract\OsSurfacePayloadInterface;

/**
 * The Files dialog is one standalone page whose script drives the markup by
 * id. A renamed element or a typo in a lookup leaves a dead screen with no
 * error anywhere, so that coupling is what these tests hold.
 */
final class FilesAppHandlerTest extends TestCase
{
    #[Test]
    public function the_page_is_html_with_the_shell_the_script_starts_from(): void
    {
        $response = $this->render();

        self::assertStringStartsWith('text/html', (string) ($response->getHeaders()['Content-Type'] ?? ''));
        $markup = (string) preg_replace('#<script\b[^>]*>.*?</script>#s', '', (string) $response->getContent());
        foreach (['crumb', 'status', 'main'] as $id) {
            self::assertStringContainsString('id="' . $id . '"', $markup, "the shell lacks #{$id}");
        }
    }

    // verify:accept-test-change the script moved to Static/js/files-app.js; its lookups are read there, the page must link it
    #[Test]
    public function every_element_the_script_looks_up_is_defined_on_the_page(): void
    {
        $page = (string) $this->render()->getContent();
        self::assertMatchesRegularExpression('#<script src="/assets/files/js/files-app\\.js\\?v=[^"]+"></script>#', $page);
        // The script also writes markup of its own, so an id it creates counts as defined.
        $script = (string) file_get_contents(dirname(__DIR__, 2) . '/src/Application/Static/js/files-app.js');
        $html = $page . $script;
        preg_match_all("/getElementById\\('([A-Za-z0-9_-]+)'\\)/", $script, $m);

        self::assertNotEmpty($m[1]);
        foreach (array_unique($m[1]) as $id) {
            self::assertStringContainsString('id="' . $id . '"', $html, "the script looks up #{$id}, which nothing on the page defines");
        }
    }

    /**
     * The colours are the OS's: this page only gives them the names its rules use. Since July every
     * dark token here named itself (--text:var(--text)), a cycle, and the colours silently fell away.
     */
    #[Test]
    public function every_colour_of_the_page_is_one_the_os_sets(): void
    {
        // verify:accept-test-change -- the page has no palettes of its own any more; what each name leads to is checked instead
        $html = (string) $this->render()->getContent();
        self::assertStringContainsString('css/tokens.css', $head = OsAppHead::html());
        self::assertStringContainsString($head, $html);
        self::assertSame(1, preg_match('/<style>(.*?)<\/style>/s', $html, $style));
        self::assertSame(0, preg_match_all('/#[0-9a-f]{3,8}\b|rgba?\(\s*\d/i', $style[1]), 'a colour of its own');

        $css = \dirname((string) (new \ReflectionClass(OsAppHead::class))->getFileName(), 2) . '/Static/css/';
        preg_match_all('/^\s*(--[a-z0-9-]+):/m', file_get_contents($css . 'tokens.css') . file_get_contents($css . 'app.css'), $os);
        self::assertSame(1, preg_match('/:root\{([^}]*)\}/', $style[1], $root));
        self::assertSame(8, preg_match_all('/(--[a-z0-9-]+):var\((--[a-z0-9-]+)\)/', $root[1], $named));
        self::assertSame([], array_values(array_diff($named[2], $os[1])), 'leads to nothing the OS sets');

        preg_match_all('/var\((--[a-z0-9-]+)\)/', $style[1], $used);
        self::assertSame([], array_values(array_diff(array_unique($used[1]), $named[1], $os[1])), 'read, and set nowhere');
    }

    #[Test]
    public function the_window_is_a_console_surface_the_files_skill_opens(): void
    {
        $route = (new \ReflectionClass(FilesAppPayload::class))->getAttributes(AsProtectedPayload::class)[0]->newInstance();
        // verify:accept-test-change -- the window is declared #[AsApp] now (MCP rename, tk-mcp-tool-attribute-rename); same check on its entry
        $skill = (new \ReflectionClass(FilesSkill::class))->getAttributes(AsApp::class)[0]->newInstance();

        self::assertInstanceOf(OsSurfacePayloadInterface::class, new FilesAppPayload(), 'gated as an OS console window, not merely signed in');
        self::assertSame('/os/app/files', $route->path);
        self::assertSame($route->path, $skill->entry, 'the skill opens the window it names');
        self::assertSame([], (new FilesAppPayload())->validate());
    }

    private function render(): ResourceResponse
    {
        $resource = (new \ReflectionClass(ResourceResponse::class))->newInstanceWithoutConstructor();

        return (new FilesAppHandler())->handle(new FilesAppPayload(), $resource);
    }
}
