<?php

namespace App\Modules\Payroll\Services;

use InvalidArgumentException;

/**
 * Évaluateur d'expressions des règles de paie de type « formula » : nombres, variables
 * (codes de rubriques déjà calculées, GROSS, TAXABLE, CONTRIBUTORY, WORKED_DAYS...), opérateurs
 * + - * / ( ), comparaisons < <= > >= == != (vrai = 1) et fonctions min, max, abs, round, floor,
 * ceil, if(condition, alors, sinon). Aucun code PHP n'est jamais exécuté (pas d'eval).
 */
final class Formula
{
    private array $tokens = [];

    private int $pos = 0;

    private array $vars = [];

    /** @param array<string, float> $vars */
    public static function evaluate(string $expression, array $vars): float
    {
        $parser = new self;
        $parser->tokens = self::tokenize($expression);
        $parser->vars = array_change_key_case($vars, CASE_UPPER);
        $value = $parser->comparison();
        if ($parser->pos < count($parser->tokens)) {
            throw new InvalidArgumentException('Unexpected token '.$parser->tokens[$parser->pos][1]);
        }

        return $value;
    }

    /** Vérifie la syntaxe et renvoie les variables utilisées. @return list<string> */
    public static function variables(string $expression): array
    {
        $vars = [];
        foreach (self::tokenize($expression) as $i => [$type, $value]) {
            if ($type === 'id') {
                $vars[] = strtoupper($value);
            }
        }
        $parser = new self;
        $parser->tokens = self::tokenize($expression);
        $parser->vars = array_fill_keys($vars, 1.0);
        $parser->comparison();
        if ($parser->pos < count($parser->tokens)) {
            throw new InvalidArgumentException('Unexpected token '.$parser->tokens[$parser->pos][1]);
        }

        return array_values(array_unique(array_diff($vars, ['MIN', 'MAX', 'ABS', 'ROUND', 'FLOOR', 'CEIL', 'IF'])));
    }

    private static function tokenize(string $s): array
    {
        if (strlen($s) > 2000) {
            throw new InvalidArgumentException('Expression too long');
        }
        preg_match_all('/\s*(?:(\d+(?:\.\d+)?)|([A-Za-z_][A-Za-z0-9_]*)|(<=|>=|==|!=|[-+*\/(),<>]))/A', $s, $m, PREG_SET_ORDER);
        $tokens = [];
        $consumed = 0;
        foreach ($m as $match) {
            $consumed += strlen($match[0]);
            if (($match[1] ?? '') !== '') {
                $tokens[] = ['num', $match[1]];
            } elseif (($match[2] ?? '') !== '') {
                $tokens[] = ['id', $match[2]];
            } else {
                $tokens[] = ['op', $match[3]];
            }
        }
        if (trim(substr($s, $consumed)) !== '') {
            throw new InvalidArgumentException('Invalid character near '.substr($s, $consumed, 10));
        }

        return $tokens;
    }

    private function peek(): ?string
    {
        return $this->tokens[$this->pos][1] ?? null;
    }

    private function expect(string $op): void
    {
        if ($this->peek() !== $op) {
            throw new InvalidArgumentException("Expected {$op}");
        }
        $this->pos++;
    }

    private function comparison(): float
    {
        $left = $this->sum();
        while (in_array($this->peek(), ['<', '<=', '>', '>=', '==', '!='], true)) {
            $op = $this->tokens[$this->pos++][1];
            $right = $this->sum();
            $left = (float) match ($op) {
                '<' => $left < $right, '<=' => $left <= $right, '>' => $left > $right,
                '>=' => $left >= $right, '==' => abs($left - $right) < 1e-9, '!=' => abs($left - $right) >= 1e-9,
            };
        }

        return $left;
    }

    private function sum(): float
    {
        $value = $this->product();
        while (in_array($this->peek(), ['+', '-'], true)) {
            $op = $this->tokens[$this->pos++][1];
            $right = $this->product();
            $value = $op === '+' ? $value + $right : $value - $right;
        }

        return $value;
    }

    private function product(): float
    {
        $value = $this->unary();
        while (in_array($this->peek(), ['*', '/'], true)) {
            $op = $this->tokens[$this->pos++][1];
            $right = $this->unary();
            if ($op === '/') {
                $value = $right == 0.0 ? 0.0 : $value / $right;
            } else {
                $value *= $right;
            }
        }

        return $value;
    }

    private function unary(): float
    {
        if ($this->peek() === '-') {
            $this->pos++;

            return -$this->unary();
        }
        if ($this->peek() === '+') {
            $this->pos++;

            return $this->unary();
        }

        return $this->primary();
    }

    private function primary(): float
    {
        $token = $this->tokens[$this->pos] ?? null;
        if (! $token) {
            throw new InvalidArgumentException('Unexpected end of expression');
        }
        $this->pos++;
        if ($token[0] === 'num') {
            return (float) $token[1];
        }
        if ($token[1] === '(') {
            $value = $this->comparison();
            $this->expect(')');

            return $value;
        }
        if ($token[0] !== 'id') {
            throw new InvalidArgumentException('Unexpected token '.$token[1]);
        }
        $name = strtoupper($token[1]);
        if ($this->peek() === '(') {
            $this->pos++;
            $args = [];
            if ($this->peek() !== ')') {
                $args[] = $this->comparison();
                while ($this->peek() === ',') {
                    $this->pos++;
                    $args[] = $this->comparison();
                }
            }
            $this->expect(')');

            return $this->call($name, $args);
        }

        return (float) ($this->vars[$name] ?? 0.0);
    }

    private function call(string $name, array $args): float
    {
        $count = count($args);
        $ok = match ($name) {
            'MIN', 'MAX' => $count >= 1,
            'ABS', 'FLOOR', 'CEIL' => $count === 1,
            'ROUND' => $count === 1 || $count === 2,
            'IF' => $count === 3,
            default => throw new InvalidArgumentException("Unknown function {$name}"),
        };
        if (! $ok) {
            throw new InvalidArgumentException("Wrong number of arguments for {$name}");
        }

        return match ($name) {
            'MIN' => min($args), 'MAX' => max($args), 'ABS' => abs($args[0]),
            'FLOOR' => floor($args[0]), 'CEIL' => ceil($args[0]),
            'ROUND' => round($args[0], (int) ($args[1] ?? 0)),
            'IF' => $args[0] != 0.0 ? $args[1] : $args[2],
        };
    }
}
