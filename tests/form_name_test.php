<?php
require_once __DIR__ . '/../includes/form_name_helper.php';
$fail = 0;
function check($n, $ok, $x = null) { global $fail; if (!$ok) { $fail++; } echo ($ok ? 'PASS' : 'FAIL') . " - $n" . ($ok ? '' : ' ' . json_encode($x)) . "\n"; }
function one($body) { return detectForms("<html><head><title>T</title></head><body>$body</body></html>"); }
$f = one('<section><h2>Contact Us</h2><form class="elementor-form" name="Test Form"><label for="e">Email *</label><input id="e" type="email"><input type="hidden" name="x"><button type="submit">Send</button></form></section>');
check('Elementor form', count($f) === 1 && $f[0]['suggestion'] === 'Contact Enquiry Form' && $f[0]['fields'] === ['Email'] && $f[0]['state'] === 'bad', $f);
check('good name kept', one('<form class="elementor-form" name="Kitchen Quote Form"><input type="text"></form>')[0]['state'] === 'good');
$f = one('<section><h2>Join Our Newsletter</h2><form class="elementor-form" name="Form 1"><input type="email" placeholder="Email"><button>Subscribe</button></form><form class="elementor-form" name="Form 2"><input type="text" placeholder="Name"><button>Submit</button></form></section>');
check('heading is not shared by the next form', $f[0]['suggestion'] === 'Newsletter Signup Form' && $f[1]['heading'] === '' && $f[1]['suggestion'] === '', $f);
check('heading stays in its section', one('<div><section><h2>Contact Us</h2></section><section><form class="elementor-form" name="Form 1"><input type="email"></form></section></div>')[0]['heading'] === '');
check('search, login, comment and cart forms are skipped', one('<form role="search"><input type="search"></form><form id="loginform"><input type="text"></form><form id="commentform" class="comment-form"><textarea></textarea></form><form class="woocommerce-cart-form"><input type="number"></form>') === []);
check('other form without a name is not called bad', one('<form class="wpcf7-form" aria-label="Contact form"><input type="email"></form>')[0]['state'] === 'unknown');
check('forms in scripts and comments are ignored', one('<!-- <form name="x"><input></form> --><script>"<form name=1><input></form>"</script>') === []);
check('empty page', detectForms('') === []);
$g = groupForms([['url' => 'a', 'forms' => $f], ['url' => 'b', 'forms' => $f]]);
check('same form is listed once with both pages', count($g) === 2 && $g[0]['pages'] === ['a', 'b'], $g);
$all = [];
foreach (glob(__DIR__ . '/../demo-site/*.html') as $p) { $all = array_merge($all, detectForms(file_get_contents($p))); }
if ($all) { check('test site has at least 25 forms, 2 with good names', count($all) >= 25 && count(array_filter($all, function ($r) { return $r['state'] === 'good'; })) === 2, count($all)); }
if (in_array('-v', $argv, true)) { foreach ($all as $r) { printf("%-30s %-28s -> %s\n", $r['heading'], $r['name'], $r['suggestion'] ?: '(' . ($r['state'] === 'good' ? 'good' : $r['reason']) . ')'); } }
exit($fail ? 1 : 0);
