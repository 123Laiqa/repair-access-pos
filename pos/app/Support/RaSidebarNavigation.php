<?php

namespace App\Support;

use App\Models\User;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

class RaSidebarNavigation
{
    public static function render(string $html, User $user): string
    {
        if (!class_exists(DOMDocument::class)) {
            return $html;
        }

        $previous = libxml_use_internal_errors(true);

        try {
            $dom = new DOMDocument('1.0', 'UTF-8');

            $dom->loadHTML(
                '<?xml encoding="UTF-8"><div id="ra-nav-root">'
                .$html.'</div>',
                LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
            );

            $xpath = new DOMXPath($dom);
            $root = $xpath->query('//*[@id="ra-nav-root"]')->item(0);

            if (!$root instanceof DOMElement) {
                return $html;
            }

            $groups = [];
            $current = 'Workspace';

            foreach (iterator_to_array($root->childNodes) as $node) {
                if (!$node instanceof DOMElement) {
                    continue;
                }

                if (
                    $node->tagName === 'div'
                    && self::hasClass($node, 'nav-label')
                ) {
                    $current = trim($node->textContent);
                    continue;
                }

                $group = self::targetGroup($current, $node);
                $groups[$group][] = $node;
            }

            while ($root->firstChild) {
                $root->removeChild($root->firstChild);
            }

            $priority = [
                'Workspace',
                'Retail & POS',
                'Retail Tools',
                'Repair Management',
                'VAT & Tax',
                'Procurement',
                'Trade Repairs',
                'Corporate Repairs',
                'Customer Service',
                'Catalogue Management',
                'Management',
                'Wholesale Marketplace',
            ];

            $order = array_flip($priority);

            uksort($groups, static function ($a, $b) use ($order) {
                return ($order[$a] ?? 100) <=> ($order[$b] ?? 100);
            });

            foreach ($groups as $name => $items) {
                if ($name === 'Workspace') {
                    foreach ($items as $item) {
                        $root->appendChild($item);
                    }
                    continue;
                }

                $details = $dom->createElement('details');
                $details->setAttribute('class', 'ra-nav-group');

                $summary = $dom->createElement('summary');
                $summary->appendChild($dom->createTextNode($name));
                $details->appendChild($summary);

                $active = false;

                foreach ($items as $item) {
                    if (self::hasClass($item, 'active')) {
                        $active = true;
                    }

                    $details->appendChild($item);
                }

                if ($active || $name === 'Retail & POS') {
                    $details->setAttribute('open', 'open');
                }

                $root->appendChild($details);
            }

            $result = '';

            foreach ($root->childNodes as $node) {
                $result .= $dom->saveHTML($node);
            }

            return $result;
        } catch (\Throwable $e) {
            report($e);
            return $html;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private static function hasClass(DOMElement $node, string $class): bool
    {
        return in_array(
            $class,
            preg_split('/\s+/', trim($node->getAttribute('class'))),
            true
        );
    }

    private static function targetGroup(string $group, DOMElement $node): string
    {
        if (self::hasClass($node, 'counter-action')) {
            return 'Retail & POS';
        }
        if ($node->tagName !== 'a') {
            return $group === 'Store operations'
                ? 'Retail Tools'
                : $group;
        }

        $href = html_entity_decode(
            $node->getAttribute('href'),
            ENT_QUOTES | ENT_HTML5,
            'UTF-8'
        );

        $path = parse_url($href, PHP_URL_PATH);
        $path = is_string($path) ? rtrim($path, '/') : '';

        $text = strtolower(trim(preg_replace(
            '/\s+/',
            ' ',
            $node->textContent
        )));

        // Existing routes only; no new permissions or links.
        if (in_array($path, [
            '/pos/products',
            '/pos/inventory',
            '/pos/customers',
        ], true) || str_starts_with($path, '/pos/stock')) {
            return 'Retail Tools';
        }

        if ($group !== 'Store operations') {
            return $group;
        }

        if (preg_match(
            '/vat|margin evidence|margin preflight/',
            $text
        )) {
            return 'VAT & Tax';
        }

        if (preg_match(
            '/procurement|purchase orders/',
            $text
        )) {
            return 'Procurement';
        }

        if (preg_match(
            '/repair|loaner|storage bins|workload|ageing|follow-ups|reminder queue|operations report/',
            $text
        )) {
            return 'Repair Management';
        }

        return 'Retail Tools';
    }
}
