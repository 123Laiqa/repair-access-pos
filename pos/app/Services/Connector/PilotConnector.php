<?php

namespace App\Services\Connector;

use App\Models\User;

/** Customer chat profiles only. No outbound client or credential forwarding. */
final class PilotConnector
{
    private const PROFILES = [
        // No verified custom-connector callback yet. An environment variable cannot invent one.
        'grok' => ['Grok', 'New Connector → Custom', []],
        'mistral' => ['Mistral Vibe Work', 'Custom MCP Connector · Keep manual approval on', []],
        'perplexity' => ['Perplexity', 'Add MCP connector · Per-member OAuth only', ['https://www.perplexity.ai/rest/connections/oauth_callback', 'https://enterprise.perplexity.ai/rest/connections/oauth_callback']],
    ];

    public static function supports(string $key): bool
    {
        return isset(self::PROFILES[$key]);
    }

    public static function profile(string $key, string $shops, string $callback): array
    {
        [$name, $setup, $allowed] = self::PROFILES[$key];
        $ready = preg_match('/^[1-9][0-9]*(?:,[1-9][0-9]*)*$/D', $shops)
            && in_array($callback, $allowed, true);

        return compact('name', 'setup') + [
            'shops' => $ready ? $shops : '',
            'redirects' => $ready ? [$callback] : [],
            'sees' => false,
        ];
    }

    public static function guide(): string
    {
        return 'Read your shop and current branch. Owners and managers may preview an anonymous repair intake. Nothing is saved or sent. Review and enter any booking yourself in the POS. Never request credentials or customer data.';
    }

    public static function tools(User $user): array
    {
        $tools = [];
        if (in_array($user->ra_role, ['owner', 'manager', 'cashier', 'technician'], true)) {
            $tools[] = self::tool('shop_info', 'Read shop, branch and role.', []);
        }
        if (in_array($user->ra_role, ['owner', 'manager'], true)) {
            $tools[] = self::tool('preview_repair', 'Preview an anonymous intake for manual review. No booking is saved.', [
                'device' => ['type' => 'string', 'enum' => ['phone', 'tablet', 'laptop']],
                'service' => ['type' => 'string', 'enum' => ['screen', 'battery', 'diagnosis']],
            ]);
        }
        return $tools;
    }

    private static function tool(string $name, string $description, array $properties): array
    {
        return compact('name', 'description') + [
            'inputSchema' => ['type' => 'object', 'properties' => (object) $properties,
                'required' => array_keys($properties), 'additionalProperties' => false],
            'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'openWorldHint' => false],
        ];
    }

    public static function valid(User $user, string $name, array $args): bool
    {
        $schema = collect(self::tools($user))->firstWhere('name', $name)['inputSchema'] ?? null;
        if (!$schema || count($args) !== count($schema['required'])) return false;
        foreach ($schema['properties'] as $key => $property) {
            if (!in_array($args[$key] ?? null, $property['enum'], true)) return false;
        }
        return true;
    }
}
