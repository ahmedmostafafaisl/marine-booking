<?php

namespace Tests\Feature\Admin;

use Illuminate\Support\Facades\Blade;
use ParseError;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * Blade compiles a view to PHP, but compiling it does not PARSE it. A template can compile
 * "successfully" into code that is not valid PHP, and the error only appears when that
 * page is first opened, as a server error that hides its real cause.
 *
 * The usual culprit: an inline `@php($x = ...)` followed anywhere later in the same file
 * by a block `@php ... @endphp`. Blade pairs the inline one with the LATER @endphp and
 * swallows the HTML between them into a PHP block. This test compiles every view and parses
 * the generated PHP, so such a mistake fails here instead of on a live page.
 */
class BladeViewsCompileTest extends TestCase
{
    public function test_every_view_compiles_to_valid_php(): void
    {
        $views = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('views'), RecursiveDirectoryIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if (str_ends_with($file->getFilename(), '.blade.php')) {
                $views[] = $file->getPathname();
            }
        }

        $this->assertGreaterThan(50, count($views), 'Expected to find the whole set of views.');

        $broken = [];

        foreach ($views as $path) {
            if (($problem = $this->problemIn(file_get_contents($path))) !== null) {
                $broken[] = str_replace(resource_path('views').'/', '', $path).': '.$problem;
            }
        }

        $this->assertSame([], $broken, "These views compile to invalid PHP:\n - ".implode("\n - ", $broken));
    }

    /**
     * What is wrong with the PHP a template compiles to, or null. Two ways it shows, and the check looks for both:
     *  - invalid PHP (a ParseError): the page is a server error;
     *  - a PHP block that opens as `<?php(` or `<?php$x`: PHP only opens a block when whitespace follows `<?php`, so the whole block is PRINTED as text on the page, with no error at
     *    all. This is what the trap below compiles to in the current Blade (older versions gave a ParseError), so a check for parse errors alone would let it through.
     */
    private function problemIn(string $template): ?string
    {
        $compiled = Blade::compileString($template);

        if (preg_match('/<\?php(?![\s=])/', $compiled, $m, PREG_OFFSET_CAPTURE)) {
            return 'a PHP block is opened without whitespace after <?php, so it is printed as text (line '.(substr_count(substr($compiled, 0, $m[0][1]), "\n") + 1).' of the compiled view)';
        }

        try {
            token_get_all($compiled, TOKEN_PARSE);
        } catch (ParseError $e) {
            return $e->getMessage().' (line '.$e->getLine().' of the compiled view)';
        }

        return null;
    }

    public function test_the_check_really_catches_the_inline_php_trap(): void
    {
        // Proves the test above is not vacuous: the exact mistake that broke two pages (an inline @php(...) paired with a later @php ... @endphp block).
        $trap = "@php(\$deleted = true)\n<div>hello</div>\n@php\n    \$other = 1;\n@endphp\n";

        $this->assertNotNull($this->problemIn($trap), 'the trap must be reported');
    }

    public function test_the_check_does_not_flag_correct_php_blocks(): void
    {
        $inlineOnly = "@php(\$a = 1)\n<p>{{ \$a }}</p>\n@if (true)\nyes\n@endif\n@foreach ([1] as \$i)\n{{ \$i }}\n@endforeach\n";
        $blockOnly = "<p>x</p>\n@php\n    \$b = 2;\n@endphp\n<p>{{ \$b }}</p>\n@php\n    \$c = 3;\n@endphp\n";

        $this->assertNull($this->problemIn($inlineOnly));
        $this->assertNull($this->problemIn($blockOnly));
    }
}
