<?php
require_once __DIR__ . '/../includes/dummy_content_helper.php';
$failed = 0; $total = 0;
function check($name, $ok, $extra = null) { global $failed, $total; $total++; if (!$ok) { $failed++; } echo ($ok ? 'PASS' : 'FAIL') . " - $name" . ($ok ? '' : ' ' . json_encode($extra, JSON_UNESCAPED_UNICODE)) . "\n"; }
function found($html, array $ignored = []) { $r = detectDummyContent("<html><head><title>T</title></head><body>$html</body></html>", 'https://site.in/p', $ignored); return array_map(function ($f) { return $f['type'] . ':' . $f['matched_text']; }, $r['findings']); }
function expectOnly($name, $html, array $want) { $got = found($html); sort($got); sort($want); check($name, $got === $want, $got); }

// Must be reported.
expectOnly('lorem text', '<p>Lorem ipsum is filler</p>', ['lorem_ipsum:Lorem ipsum']);
foreach (['Add Your Heading Text Here', 'Your text here', 'This is the heading', 'Click edit button to change this text', 'This is an example page', 'Your Company Name', 'Just another WordPress site', 'Hello world!', 'Sample Page', '[Your Company]', 'Accordion #1', '123 Main Street', 'Insert your content here', 'I am slide content', 'This is dummy text for now'] as $t) {
    $got = found("<div>$t</div>"); check("placeholder: $t", $got && strpos($got[0], 'placeholder:') === 0, $got);
}
foreach (['(123) 456-7890', '+1 234 567 8901', '0000000000', '+91 98765 43210', '999-999-9999', '1800 123 4567', '212-555-0147', 'xxx-xxx-xxxx', '+91 1234567890', '111-222-3333'] as $t) {
    expectOnly("phone: $t", "<p>Call $t today</p>", ["phone:$t"]);
}
foreach (['info@example.com', 'you@yourdomain.com', 'test@candid.in', 'john.doe@gmail.com', 'x@mailinator.com', 'hello@site.test', 'yourname@gmail.com', 'info@yoursite.co.in'] as $t) {
    expectOnly("email: $t", "<p>Write to $t.</p>", ["email:$t"]);
}
foreach (['https://via.placeholder.com/300', 'https://placehold.co/600x400', 'https://picsum.photos/200', '/wp-content/plugins/elementor/assets/images/placeholder.png', '/wp-content/uploads/woocommerce-placeholder-300x300.png', '/a/demo-image-2.jpg', '/a/dummy.jpg', 'https://i0.wp.com/via.placeholder.com/150'] as $t) {
    expectOnly("image: $t", "<img src=\"$t\">", ["demo_image:$t"]);
}
expectOnly('background image', '<div style="background-image:url(\'https://placehold.co/900\')"></div>', ['demo_image:https://placehold.co/900']);
expectOnly('phone only in link', '<a href="tel:+911234567890">Call us</a>', ['phone:+911234567890']);
expectOnly('email only in link', '<a href="mailto:info@example.com?subject=Hi">Mail us</a>', ['email:info@example.com']);
expectOnly('shown and linked counts once', '<a href="tel:1234567890">123-456-7890</a>', ['phone:123-456-7890']);
expectOnly('John Doe', '<p>John Doe</p>', ['testimonial:John Doe']);
expectOnly('lorem inside a testimonial', '<p>Lorem ipsum outside</p><div class="elementor-testimonial-content">Lorem ipsum great service</div>', ['lorem_ipsum:Lorem ipsum', 'testimonial:Lorem ipsum']);
expectOnly('cloudflare email', '<a data-cfemail="' . bin2hex("\x2a" . ('info@example.com' ^ str_repeat("\x2a", 16))) . '">[email]</a>', ['email:info@example.com']);

// Must stay quiet: real content that looks similar.
foreach ([
    'real Indian mobile' => '<p>+91 81695 21084, 98555 01234, 022 2781 4567</p>',
    'real US number' => '<p>(415) 392-6817</p>',
    'real emails' => '<p>clients@candiddigital.in, testimonials@brand.com, contest@brand.com, demo@brand.com</p>',
    'form labels' => '<form><label>Your Company Name</label><input placeholder="you@example.com"><textarea>Your message here</textarea></form>',
    'lazy loaded real image' => '<img src="/lazy/placeholder.gif" data-src="/uploads/team.jpg">',
    'free sample photo' => '<img src="/uploads/free-sample-pack.jpg"><img src="/uploads/demolition.jpg">',
    'dates, prices, order ids' => '<p>2024-10-12 to 2025-01-15, Rs 1,23,456.00, GST 27ABCDE1234F1Z5, ISBN 978-3-16-148410-0, 2020 2021 2022</p>',
    'script and comments' => '<script>var a="info@example.com 1234567890"</script><!-- Lorem ipsum --><noscript>Lorem ipsum</noscript>',
    'normal copy' => '<h1>Hello and welcome</h1><p>Place your order here. Sample our menu. Read this page to learn more about our company name change.</p>',
    'sentences with doe' => '<p>John does this well. Jane Doerr leads the team.</p>',
    'gstin and map links' => '<a href="https://maps.google.com/?q=19.0330,73.0297">Map</a><p>19.0330, 73.0297</p>',
] as $name => $html) {
    expectOnly("quiet: $name", $html, []);
}
check('ignored item is skipped', found('<p>John Doe</p>', [dummyFindingKey('testimonial', 'john doe', 'JOHN  DOE') => true]) === []);
$one = detectDummyContent('<body><p>Lorem ipsum one</p></body>')['findings'][0];
check('allowing one text does not allow others', found('<p>Lorem ipsum one</p><p>Lorem ipsum two</p>', [dummyFindingKey('lorem_ipsum', $one['matched_text'], $one['context']) => true]) === ['lorem_ipsum:Lorem ipsum']);
check('one finding per paragraph', count(found('<p>Lorem ipsum dolor sit amet, consectetur adipiscing elit, sed do eiusmod tempor incididunt ut labore et dolore magna aliqua. Ut enim ad minim veniam, quis nostrud exercitation</p>')) === 1);
$r = detectDummyContent('<body><p>Café Lorem ipsum नमस्ते</p><p>John Doe</p></body>', 'u');
check('counts by type', $r['by_type']['lorem_ipsum'] === 1 && $r['by_type']['testimonial'] === 1 && $r['count'] === 2, $r['by_type']);
check('context keeps Unicode', $r['findings'][0]['context'] === 'Café Lorem ipsum नमस्ते', $r['findings'][0]);
check('empty and broken pages', !detectDummyContent('')['found'] && !detectDummyContent('<div><p>ok')['found']);
echo "\n$total tests; $failed failed.\n";
exit($failed ? 1 : 0);
