<?php
/**
 * The deployment guide (docs/DEPLOYMENT.md) is readable under the Developer tab, super administrator only,
 * rendered on the server by a small markdown renderer that escapes everything it does not understand.
 *
 * Run: php tests/test_deployment_guide_page.php
 */
require_once(__DIR__ . '/../vendor/autoload.php');
$root = dirname(__DIR__);
$fail = 0;
function check($name, $ok) { global $fail; echo ($ok ? 'PASS' : 'FAIL') . " - $name\n"; if (!$ok) $fail++; }

check('renderer exists', class_exists('App\Support\MarkdownLite'));
$md = "# Title\n\nSome **bold** and `code <b>` and a [link](https://example.com/x?a=1&b=2).\n\n- one\n- two\n\n- [ ] todo item\n\n| A | B |\n|---|---|\n| 1 | <script>x</script> |\n\n```bash\nphp health.php <x>\n```\n\n[bad](javascript:alert(1))\n\n<img src=x onerror=alert(1)>\n";
$h = class_exists('App\Support\MarkdownLite') ? \App\Support\MarkdownLite::render($md) : '';
check('heading', str_contains($h, '<h1') && str_contains($h, 'Title'));
check('bold and inline code, code escaped', str_contains($h, '<strong>bold</strong>') && str_contains($h, '<code>code &lt;b&gt;</code>'));
check('https link kept, ampersand escaped', str_contains($h, 'href="https://example.com/x?a=1&amp;b=2"'));
check('javascript: links are not links', !str_contains($h, 'href="javascript'));
check('lists', substr_count($h, '<li') >= 3 && str_contains($h, '<ul'));
check('task items show an empty box', str_contains($h, 'todo item') && !str_contains($h, '[ ]'));
check('table with escaped cells', str_contains($h, '<table') && str_contains($h, '<th') && str_contains($h, '&lt;script&gt;x&lt;/script&gt;'));
check('fenced code block is escaped and kept as is', str_contains($h, '<pre') && str_contains($h, 'php health.php &lt;x&gt;'));
check('raw html is never passed through', !str_contains($h, '<script>') && !str_contains($h, '<img'));

$real = class_exists('App\Support\MarkdownLite') ? \App\Support\MarkdownLite::render((string)file_get_contents($root . '/docs/DEPLOYMENT.md')) : '';
check('the real guide renders with its main sections', str_contains($real, 'Deploying and operating') && str_contains($real, 'Monitoring') && str_contains($real, '<table') && str_contains($real, '<pre'));

$pg = @file_get_contents($root . '/admin/developer/deployment_guide.php');
$menu = file_get_contents($root . '/admin/inc/menus/11_developer.php');
check('page exists, read-only, reads the guide file', $pg !== false && str_contains($pg, 'DEPLOYMENT.md') && !str_contains($pg, '<form') && !str_contains($pg, '$_POST'));
check('page copes with a missing file', $pg !== false && str_contains($pg, 'is_file'));
check('linked in the Developer menu', str_contains($menu, 'page=developer/deployment_guide'));
check('super administrator only', \App\Support\Permissions::forPage('developer/deployment_guide') === \App\Support\Permissions::SUPER_ONLY);
exit($fail ? 1 : 0);
