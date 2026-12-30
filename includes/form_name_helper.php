<?php
/**
 * Form name check: finds the forms in a page's HTML, flags bad names and suggests better ones.
 *
 * The two classes in form_names/ are exact copies from the Form Name Fixer plugin, so the website
 * and the plugin always give the same answer. Update them there first, then copy them here.
 */

namespace Form_Name_Fixer {
    if (!defined('ABSPATH')) {
        define('ABSPATH', __DIR__ . '/');
    }
    if (!function_exists(__NAMESPACE__ . '\\__')) {
        function __($text, $domain = '') {
            return $text;
        }
    }
    require_once __DIR__ . '/form_names/class-name-checker.php';
    require_once __DIR__ . '/form_names/class-name-suggester.php';
}

namespace {
    require_once __DIR__ . '/dummy_content_helper.php';

    function _formText(?DOMNode $node): string {
        return $node ? trim((string)preg_replace('/\s+/u', ' ', $node->textContent)) : '';
    }

    /** Search, login, comment and shop forms are parts of the theme, not forms anyone names. */
    function _isThemeForm(DOMElement $form): bool {
        $marks = strtolower($form->getAttribute('class') . ' ' . $form->getAttribute('id') . ' ' . $form->getAttribute('role') . ' ' . $form->getAttribute('action'));
        return (bool)preg_match('/\bsearch|search-?form|login|lost-?password|comment-?form|wp-comments-post|woocommerce|\bcart\b|variations_form|checkout/', $marks);
    }

    /** The closest heading above the form, inside the same section and not used by an earlier form. */
    function _formHeading(DOMXPath $xpath, DOMElement $form): string {
        $inside = $xpath->query('.//h1|.//h2|.//h3|.//h4', $form)->item(0);
        if ($inside) {
            return _formText($inside);
        }
        for ($box = $form->parentNode; $box instanceof DOMElement && !in_array($box->nodeName, ['body', 'main', 'html'], true); $box = $box->parentNode) {
            $last = null;
            foreach ($xpath->query('.//h1|.//h2|.//h3|.//h4|.//form', $box) as $node) {
                if ($node->isSameNode($form)) {
                    break;
                }
                $last = $node->nodeName === 'form' ? null : $node;
            }
            if ($last) {
                return _formText($last);
            }
            if ($box->nodeName === 'section' || preg_match('/\be-parent\b|\belementor-top-section\b/', $box->getAttribute('class'))) {
                break;
            }
        }
        return '';
    }

    /**
     * Every nameable form on one page.
     *
     * 'state' is 'bad' (needs a new name), 'good', or 'unknown' when the page does not show the name.
     */
    function detectForms(string $html): array {
        $xpath = _dummyLoadDom($html);
        if (!$xpath) {
            return [];
        }
        $title = _formText($xpath->query('//title')->item(0));
        $forms = [];
        foreach ($xpath->query('//body//form') as $form) {
            $class = ' ' . $form->getAttribute('class') . ' ';
            $elementor = (bool)preg_match('/\s(?:elementor-form|ehp-form)\s/', $class);
            if (!$elementor && _isThemeForm($form)) {
                continue;
            }
            $fields = [];
            foreach ($xpath->query('.//input|.//textarea|.//select', $form) as $input) {
                $type = $input->nodeName === 'input' ? strtolower($input->getAttribute('type') ?: 'text') : $input->nodeName;
                if (in_array($type, ['hidden', 'submit', 'button', 'image', 'reset'], true)) {
                    continue;
                }
                $label = '';
                $id = $input->getAttribute('id');
                if ($id !== '' && strpos($id, '"') === false) {
                    $label = _formText($xpath->query('.//label[@for="' . $id . '"]', $form)->item(0));
                }
                $label = $label ?: _formText($xpath->query('ancestor::label', $input)->item(0));
                $label = trim(rtrim($label ?: ($input->getAttribute('aria-label') ?: $input->getAttribute('placeholder')), '* '));
                $fields[] = ['label' => mb_substr($label, 0, 80), 'type' => $type === 'file' ? 'upload' : $type];
            }
            if (!$fields) {
                continue;
            }
            $button = $xpath->query('.//button[not(@type) or @type="submit"]', $form)->item(0);
            $submit = $xpath->query('.//input[@type="submit"]', $form)->item(0);
            $buttonText = $button ? _formText($button) : ($submit ? trim($submit->getAttribute('value')) : '');

            $name = trim($form->getAttribute('name') ?: $form->getAttribute('data-name'));
            $heading = _formHeading($xpath, $form);
            $row = [
                'name' => mb_substr($name, 0, 150),
                'builder' => $elementor ? 'Elementor' : 'Other',
                'heading' => mb_substr($heading, 0, 150),
                'button' => mb_substr($buttonText, 0, 80),
                'fields' => array_slice(array_values(array_filter(array_column($fields, 'label'))), 0, 12),
                'problem' => '',
                'suggestion' => '',
                'reason' => '',
            ];
            if ($name === '' && !$elementor) {
                $row['state'] = 'unknown';
                $row['reason'] = 'The page does not show a name for this form.';
            } else {
                $row['problem'] = Form_Name_Fixer\Name_Checker::problem($name);
                $row['state'] = $row['problem'] === '' ? 'good' : 'bad';
                if ($row['problem'] !== '') {
                    $s = Form_Name_Fixer\Name_Suggester::suggest(['heading' => $heading, 'button' => $buttonText, 'page_title' => $title, 'fields' => $fields]);
                    $row['suggestion'] = $s['name'];
                    $row['reason'] = $s['reason'];
                }
            }
            $forms[] = $row;
        }
        return $forms;
    }

    /** One row per distinct form, so a footer form is listed once with all its pages. */
    function groupForms(array $results): array {
        $rows = [];
        foreach ($results as $page) {
            foreach ($page['forms'] ?? [] as $form) {
                $key = sha1((string)json_encode([$form['name'], $form['heading'], $form['button'], $form['fields']]));
                $rows[$key] = $rows[$key] ?? $form + ['pages' => []];
                if (!in_array($page['url'], $rows[$key]['pages'], true)) {
                    $rows[$key]['pages'][] = $page['url'];
                }
            }
        }
        $order = ['bad' => 0, 'unknown' => 1, 'good' => 2];
        $rows = array_values($rows);
        usort($rows, function ($a, $b) use ($order) {
            return [$order[$a['state']], $a['pages'][0]] <=> [$order[$b['state']], $b['pages'][0]];
        });
        return $rows;
    }
}
