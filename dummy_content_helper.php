<?php
/**
 * Dummy content detection: the six checks of SOP Part 3.
 *
 * Lorem Ipsum still comes from detectLoremIpsum(); this file adds placeholder text, demo images,
 * dummy testimonials, temporary phone numbers and temporary email addresses.
 * Fixed rules only, so the same page always gives the same answer.
 */

require_once __DIR__ . '/checker_helper.php';

const DUMMY_TYPES = [
    'lorem_ipsum' => 'Lorem Ipsum text',
    'placeholder' => 'Placeholder content',
    'demo_image' => 'Demo images',
    'testimonial' => 'Dummy testimonials',
    'phone' => 'Temporary phone numbers',
    'email' => 'Temporary email addresses',
];

/** Phrases left behind by WordPress, page builders and templates. */
const DUMMY_PLACEHOLDER_PATTERNS = [
    'text_here' => '/\b(?:add|enter|type|insert|put|place|write)\s+(?:your|some|the|a)\s+(?:\w+\s+){0,2}(?:text|title|heading|content|description|paragraph|subtitle|headline)\s+here\b/i',
    'your_x_here' => '/\byour\s+(?:\w+\s+)?(?:text|title|heading|content|description|headline|tagline|logo|image|name|address)\s+(?:goes\s+)?here\b/i',
    'edit_button' => '/\bclick\s+(?:the\s+|on\s+the\s+)?edit\s+button\s+to\s+change\s+this\s+text\b/i',
    'builder_block' => '/\bI\s+am\s+(?:a\s+)?(?:text\s+block|promo\s+text|slide\s+content|item\s+content|tab\s+content)\b/i',
    'this_is_the' => '/\bthis\s+is\s+(?:the|an?)\s+(?:heading|placeholder|(?:sample|dummy|example)\s+(?:text|page|content|paragraph))\b/i',
    'dummy_text' => '/\b(?:dummy|placeholder|filler)\s+(?:text|content|copy|paragraph)\b/i',
    'wp_first_post' => '/\bwelcome\s+to\s+wordpress\.\s+this\s+is\s+your\s+first\s+post\b/i',
    'wp_tagline' => '/\bjust\s+another\s+wordpress\s+site\b/i',
    'wp_default_title' => '/^(?:sample\s+page|hello\s+world!)$/i',
    'builder_default' => '/^(?:(?:accordion|tab|toggle|(?:list\s+)?item)\s+#\s?\d+|slide\s+\d+\s+heading)$/i',
    'your_company' => '/\byour\s+(?:company|business|brand)\s+name\b/i',
    'bracketed' => '/\[(?:insert|your|company|business|client|enter)\b[^\]\r\n]{0,40}\]/i',
    'fake_address' => '/\b123\s+(?:(?:main|fake|demo|sample|any|anywhere|example)\s+(?:street|st|road|rd|avenue|ave)|street)\b/i',
];

const DUMMY_TESTIMONIAL_PATTERNS = [
    'doe_name' => '/\b(?:john|jane)\s+doe\b/i',
    'name_slot' => '/^(?:client|customer|reviewer|testimonial)(?:\'s)?\s+name$/i',
    'sample_review' => '/\b(?:sample|dummy|demo|placeholder)\s+(?:testimonial|review)\b/i',
];

/** Services that only serve filler pictures. */
const DUMMY_IMAGE_HOSTS = '~(?:^|//|/)(?:[\w-]+\.)*(?:placehold\.(?:co|it|jp)|placeholder\.com|placeholder\.pics|picsum\.photos|dummyimage\.com|placekitten\.com|placebear\.com|loremflickr\.com|fakeimg\.pl|placeimg\.com|source\.unsplash\.com|lorempixel\.com)(?:/|$)~i';
/** File names such as placeholder.png, woocommerce-placeholder-300x300.png, demo-image-2.jpg. */
const DUMMY_IMAGE_FILES = '~(?:^|[-_.])(?:placeholder|dummy|(?:demo|sample)[-_]?(?:image|img|photo|picture|pic))(?:[-_.\d]|$)~i';

const DUMMY_EMAIL_DOMAINS = '/^(?:[\w-]+\.)*(?:(?:example|domain|yourdomain|yoursite|yourwebsite|yourcompany|yourbusiness|mydomain|mysite|mywebsite|website|sitename|companyname|test|email|sample|dummy)\.(?:com|org|net|in|co|co\.in|co\.uk)|mailinator\.com|yopmail\.com|guerrillamail\.com|tempmail\.com|10minutemail\.com|(?:[\w-]+\.)?(?:test|example|invalid))$/i';
const DUMMY_EMAIL_NAMES = '/^(?:test|testing|dummy|placeholder|fake|abc|xyz|your[._-]?(?:name|email|mail)|(?:john|jane)[._-]?doe)\d*$/i';

/** Reason this phone number is temporary, or '' when it looks real. */
function dummyPhoneReason(string $raw): string {
    if (preg_match('/^[\s+().-]*x[\sx().-]{6,}$/i', $raw)) {
        return 'It is only x characters.';
    }
    $digits = (string)preg_replace('/\D/', '', $raw);
    $length = strlen($digits);
    if ($length < 7 || $length > 14) {
        return '';
    }
    // Compare without the country code when there is one.
    $number = $length > 10 ? substr($digits, -10) : $digits;
    if (preg_match('/^(\d)\1+$/', $number)) {
        return 'All digits are the same.';
    }
    $steps = [];
    for ($i = 1; $i < strlen($number); $i++) {
        $steps[((int)$number[$i] - (int)$number[$i - 1] + 10) % 10] = true;
    }
    if (count($steps) === 1 && (isset($steps[1]) || isset($steps[9]))) {
        return 'The digits just count up or down.';
    }
    if (strlen($number) === 10) {
        if (substr($number, -7) === '1234567') {
            return 'It ends in 1234567.';
        }
        if (preg_match('/^(\d)\1\1(\d)\2\2(\d)\3{3}$/', $number)) {
            return 'It is a repeated-digit pattern.';
        }
        if ($number === '9876543210' || $number === '9876543211') {
            return 'It is a well-known sample number.';
        }
        // 555-01xx is reserved for fiction in North America. Only trust that layout, because an
        // Indian mobile number can contain the same digits.
        $northAmerican = ($length === 11 && $digits[0] === '1') || preg_match('/^\(?\d{3}\)?[\s.-]+\d{3}[\s.-]+\d{4}$/', trim($raw));
        if ($northAmerican && (substr($number, 3, 5) === '55501' || substr($number, 0, 3) === '555')) {
            return '555 numbers are fictional.';
        }
    }
    return '';
}

/** Reason this email address is temporary, or '' when it looks real. */
function dummyEmailReason(string $email): string {
    $at = strrpos($email, '@');
    if ($at === false) {
        return '';
    }
    if (preg_match(DUMMY_EMAIL_DOMAINS, substr($email, $at + 1))) {
        return 'The domain is a sample or throwaway domain.';
    }
    return preg_match(DUMMY_EMAIL_NAMES, substr($email, 0, $at)) ? 'The name before @ is a test name.' : '';
}

function dummyImageReason(string $url): string {
    $url = rawurldecode(html_entity_decode(trim($url), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    if ($url === '' || stripos($url, 'data:') === 0) {
        return '';
    }
    if (preg_match(DUMMY_IMAGE_HOSTS, $url)) {
        return 'It comes from a placeholder image service.';
    }
    $file = basename((string)parse_url($url, PHP_URL_PATH));
    return preg_match(DUMMY_IMAGE_FILES, $file) ? 'The file name says it is a placeholder.' : '';
}

/** Cloudflare hides addresses in data-cfemail; the first byte is the key for the rest. */
function _dummyDecodeCfEmail(string $hex): string {
    if (strlen($hex) < 4 || strlen($hex) % 2 || !ctype_xdigit($hex)) {
        return '';
    }
    $bytes = (string)hex2bin($hex);
    return substr($bytes, 1) ^ str_repeat($bytes[0], strlen($bytes) - 1);
}

function _dummyNormalize(string $text): string {
    $text = trim((string)preg_replace('/\s+/u', ' ', _ensureUtf8String($text)));
    return function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
}

/**
 * Stable id shared with the WordPress plugin, used to skip things a person marked "not dummy".
 * Text is identified by its surrounding sentence, so allowing one "Lorem ipsum" does not allow all.
 */
function dummyFindingKey(string $type, string $text, string $context): string {
    return sha1($type . '|' . _dummyNormalize(in_array($type, ['phone', 'email', 'demo_image'], true) ? $text : $context));
}

function _dummyLoadDom(string $html): ?DOMXPath {
    if (trim($html) === '') {
        return null;
    }
    $doc = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $ok = $doc->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_COMPACT);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    return $ok ? new DOMXPath($doc) : null;
}

/**
 * Run all six checks on one page.
 *
 * Returns the detectLoremIpsum() shape, with a 'type' and 'reason' on every finding and 'by_type' counts.
 *
 * @param array $ignored Set of dummyFindingKey() values to skip.
 */
function detectDummyContent($html, $url = '', array $ignored = []): array {
    $html = (string)$html;
    $lorem = detectLoremIpsum($html, $url);
    $findings = [];
    $seen = [];

    $add = function (string $type, string $category, string $text, string $reason, array $ctx = []) use (&$findings, &$seen, $ignored, $url) {
        $text = trim(_ensureUtf8String($text));
        $context = $ctx['context'] ?? $text;
        if ($text === '' || isset($ignored[dummyFindingKey($type, $text, $context)])) {
            return;
        }
        // One finding per text block for wording, one per distinct value for the rest.
        $key = $type . '|' . (isset($ctx['block']) ? 'block ' . $ctx['block'] : _dummyNormalize($text));
        if (isset($seen[$key])) {
            return;
        }
        $seen[$key] = true;
        $findings[] = [
            'id' => substr(sha1($url . '|' . $key), 0, 12),
            'type' => $type,
            'matched_text' => $text,
            'normalized_text' => $text,
            'category' => $category,
            'reason' => $reason,
            'position' => $ctx['position'] ?? PHP_INT_MAX,
            'context_before' => $ctx['context_before'] ?? '',
            'context_after' => $ctx['context_after'] ?? '',
            'context' => $context,
            'url' => (string)$url,
        ];
    };

    $xpath = _dummyLoadDom($html);

    // Text inside testimonial or review blocks, so filler found there is reported as a testimonial.
    $testimonialText = '';
    if ($xpath) {
        $cls = 'translate(@class,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")';
        foreach ($xpath->query("//body//*[contains($cls,'testimonial')]") as $node) {
            $testimonialText .= ' ' . _extractVisibleBodyWithBlocks((string)$node->ownerDocument->saveHTML($node))['text'];
        }
        $testimonialText = _dummyNormalize($testimonialText);
    }
    $typeFor = function (string $type, string $context) use ($testimonialText): string {
        $context = _dummyNormalize(trim($context, "… \t\n"));
        return $testimonialText !== '' && $context !== '' && strpos($testimonialText, $context) !== false ? 'testimonial' : $type;
    };

    $loremBlocks = $lorem['findings'] ? _extractVisibleBodyWithBlocks($html)['blocks'] : [];
    foreach ($lorem['findings'] as $f) {
        foreach ($loremBlocks as $i => $b) {
            if ($f['position'] < $b['end']) {
                $f['block'] = $i;
                break;
            }
        }
        $add($typeFor('lorem_ipsum', $f['context']), $f['category'], $f['matched_text'], 'Lorem Ipsum filler text.', $f);
    }

    // Form labels such as "Your company name" are real content, so they are left out here.
    $body = (string)preg_replace('/<(label|select|option|textarea|button)\b[^>]*>.*?<\/\1>/is', ' ', $html);
    $visible = _extractVisibleBodyWithBlocks($body);
    foreach ($visible['blocks'] as $blockIndex => $b) {
        $block = substr($visible['text'], $b['start'], $b['end'] - $b['start']);
        $context = function (string $match, int $offset) use ($block, $b) {
            return ['position' => $b['start'] + $offset] + _extractBoundedMatchContext($block, $offset, strlen($match), $match, 60, 0, strlen($block));
        };
        foreach ([['placeholder', DUMMY_PLACEHOLDER_PATTERNS, 'Template or builder default text.'], ['testimonial', DUMMY_TESTIMONIAL_PATTERNS, 'Sample person or sample review.']] as [$type, $patterns, $reason]) {
            foreach ($patterns as $category => $pattern) {
                if (preg_match_all($pattern, $block, $m, PREG_OFFSET_CAPTURE)) {
                    foreach ($m[0] as [$match, $offset]) {
                        $ctx = $context($match, $offset);
                        $add($typeFor($type, $ctx['context']), $category, $match, $reason, $ctx + ['block' => 'text' . $blockIndex]);
                    }
                }
            }
        }
        if (preg_match_all('/(?<![\w@.\/-])\+?\(?(?:\d[\d\s().-]{5,18}\d|x{3}[)\s.-]+x{3}[\s.-]+x{4})(?![\w@\/-])/i', $block, $m, PREG_OFFSET_CAPTURE)) {
            foreach ($m[0] as [$match, $offset]) {
                // In running text, seven or more digits are only a phone number when they look like one.
                $digits = strlen((string)preg_replace('/\D/', '', $match));
                if (($digits === 0 || $digits >= 10) && ($reason = dummyPhoneReason($match)) !== '') {
                    $add('phone', 'phone', $match, $reason, $context($match, $offset));
                }
            }
        }
        if (preg_match_all('/[\w.+-]+@[\w-]+(?:\.[\w-]+)+/', $block, $m, PREG_OFFSET_CAPTURE)) {
            foreach ($m[0] as [$match, $offset]) {
                if (($reason = dummyEmailReason($match)) !== '') {
                    $add('email', 'email', $match, $reason, $context($match, $offset));
                }
            }
        }
    }

    if ($xpath) {
        // Links can hide a number or address that the visible text does not show.
        $shown = [];
        foreach ($findings as $f) {
            $shown[$f['type'] . '|' . ($f['type'] === 'phone' ? substr((string)preg_replace('/\D/', '', $f['matched_text']), -10) : _dummyNormalize($f['matched_text']))] = true;
        }
        foreach ($xpath->query('//a[@href]') as $a) {
            $href = trim($a->getAttribute('href'));
            if (!preg_match('/^(tel|mailto):([^?]+)/i', $href, $m)) {
                continue;
            }
            $value = trim(rawurldecode($m[2]));
            $isTel = strtolower($m[1]) === 'tel';
            $type = $isTel ? 'phone' : 'email';
            $reason = $isTel ? dummyPhoneReason($value) : dummyEmailReason($value);
            $key = $type . '|' . ($isTel ? substr((string)preg_replace('/\D/', '', $value), -10) : _dummyNormalize($value));
            if ($reason !== '' && !isset($shown[$key])) {
                $label = trim((string)preg_replace('/\s+/u', ' ', $a->textContent));
                $add($type, $type . '_link', $value, $reason, ['context' => 'Link' . ($label !== '' ? " “{$label}”" : '') . " goes to {$value}"]);
            }
        }
        foreach ($xpath->query('//*[@data-cfemail]') as $node) {
            $email = _dummyDecodeCfEmail($node->getAttribute('data-cfemail'));
            if ($email !== '' && ($reason = dummyEmailReason($email)) !== '') {
                $add('email', 'email', $email, $reason);
            }
        }
        foreach ($xpath->query('//img') as $img) {
            // Lazy loaders put their own placeholder in src and the real picture in a data attribute.
            $src = '';
            foreach (['data-src', 'data-lazy-src', 'data-original', 'data-lazy', 'data-srcset', 'data-lazy-srcset', 'src'] as $attr) {
                $src = trim($img->getAttribute($attr));
                if ($src !== '') {
                    $src = substr($attr, -6) === 'srcset' ? (string)strtok($src, ' ') : $src;
                    break;
                }
            }
            if (($reason = dummyImageReason($src)) !== '') {
                $alt = trim($img->getAttribute('alt'));
                $add('demo_image', 'image', $src, $reason, ['context' => $src . ($alt !== '' ? " (alt: {$alt})" : '')]);
            }
        }
    }
    if (preg_match_all('/url\(\s*(?:&quot;|["\'])?([^)"\'&\s]+)/i', $html, $m)) {
        foreach (array_unique($m[1]) as $src) {
            if (($reason = dummyImageReason($src)) !== '') {
                $add('demo_image', 'background', $src, $reason, ['context' => "Background image {$src}"]);
            }
        }
    }

    usort($findings, function ($a, $b) {
        return [$a['position'], $a['type'], $a['id']] <=> [$b['position'], $b['type'], $b['id']];
    });
    $byType = array_fill_keys(array_keys(DUMMY_TYPES), 0);
    $title = $findings ? extractHtmlPageTitle($html) : null;
    foreach ($findings as $i => $f) {
        $byType[$f['type']]++;
        $findings[$i]['occurrence_index'] = $i + 1;
        $findings[$i]['page_title'] = $title;
        if ($f['position'] === PHP_INT_MAX) {
            $findings[$i]['position'] = null;
        }
    }
    $details = [];
    foreach (array_filter($byType) as $type => $count) {
        $details[] = DUMMY_TYPES[$type] . " ({$count}x)";
    }
    return [
        'found' => (bool)$findings,
        'count' => count($findings),
        'by_type' => $byType,
        'details' => implode(', ', $details),
        'page_title' => $title,
        'findings' => array_slice($findings, 0, 200),
        'findings_truncated' => count($findings) > 200 || !empty($lorem['findings_truncated']),
    ];
}
