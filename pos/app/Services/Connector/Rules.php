<?php

namespace App\Services\Connector;

use Illuminate\Routing\Route;

/** What a POS save asks for, read from its own checks. Only names and rules: a job the page's script sends has no form to read. */
final class Rules
{
    private const WORD = '/\b(required\w*|nullable|sometimes|present|string|integer|numeric|boolean|array|date\w*|email|file|image|mimes\w*|uuid|regex|in|max|min|accepted|exists|digits\w*|Rule)\b/';

    /** @return array<string, string> box => rules */
    public static function of(?Route $route): array
    {
        $uses = $route?->getAction('uses');
        try {
            if ($uses instanceof \Closure) $src = self::source(new \ReflectionFunction($uses));
            elseif (is_string($uses)) {
                [$c, $m] = explode('@', $uses.'@__invoke');
                $class = new \ReflectionClass($c); $src = self::source($class->getMethod($m));
                // Many pages keep the checks beside the method, such as $this->productData() or self::PERSON.
                preg_match_all('/(?:\$this->|self::|static::)(\w+)\(/', $src, $calls);
                foreach (array_unique($calls[1]) as $n) if ($n !== $m && $class->hasMethod($n) && $class->getMethod($n)->getFileName() === $class->getFileName()) $src .= self::source($class->getMethod($n), true);
                preg_match_all('/self::([A-Z_]+)\b(?!\()/', $src, $consts); $more = [];
                foreach (array_unique($consts[1]) as $n) if (is_array($v = $class->getConstant($n))) foreach ($v as $k => $r) if (is_string($k) && (is_string($r) || is_array($r)) && preg_match(self::WORD, $s = is_array($r) ? implode('|', array_filter($r, 'is_string')) : $r)) $more[$k] = $s;
            } else return [];
        } catch (\ReflectionException) {
            return [];
        }
        preg_match_all('/[\'"]([A-Za-z_][\w.*]*)[\'"]\s*=>\s*(\[(?:[^\[\]]|\[(?:[^\[\]]|\[[^\[\]]*\])*\])*\]|\'[^\'\n]*\')/', $src, $m, PREG_SET_ORDER);
        $out = $more ?? [];
        foreach ($m as [, $name, $rule]) {
            if (isset($out[$name])) continue;
            if ($rule[0] === '[') {
                preg_match_all('/\'((?:[^\'\\\\]|\\\\.)*)\'/', $rule, $q);
                // A list of choices or of rules, not a row being written to the database.
                if (!preg_match('/\'(required\w*|nullable|sometimes|present|bail)\b/', $rule)) continue;
                $say = implode('|', $q[1]).(str_contains($rule, 'Rule::in(') && !preg_match('/Rule::in\(\[/', $rule) ? '|one of a set list' : '');
            } else {
                $say = trim($rule, "'");
                if (!preg_match('/^(required\w*|nullable|sometimes|present|bail|string|integer|numeric|boolean|array|email|date|file|image|uuid|in:|accepted)\b/', $say)) continue;
            }
            $out[$name] = mb_substr($say, 0, 200);
        }
        return $out;
    }

    private static function source(\ReflectionFunctionAbstract $f, bool $checks = false): string
    {
        $src = implode('', array_slice(file($f->getFileName()) ?: [], $f->getStartLine() - 1, $f->getEndLine() - $f->getStartLine() + 1));
        return !$checks || str_contains($src, 'validate(') || str_contains($src, 'required') ? $src : '';
    }

    public static function needsFile(array $rules): bool
    {
        foreach ($rules as $r) if (preg_match('/\brequired\b/', $r) && preg_match('/\b(file|image|mimes|mimetypes|extensions)\b/', $r)) return true;
        return false;
    }
}
