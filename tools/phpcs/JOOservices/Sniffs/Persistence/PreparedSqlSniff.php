<?php

declare(strict_types=1);

namespace JOOservices\Sniffs\Persistence;

use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;
use PHP_CodeSniffer\Util\Tokens;

/**
 * Fails a call on the Database port whose SQL is not fixed before the code runs.
 *
 * The first argument of column(), rows(), row() and execute() must be one
 * single-quoted literal or one constant (self::SQL, Foo::SQL, SQL). Anything else
 * (a variable, a concatenation, a double-quoted or interpolated string, a function
 * call) can carry a value into the statement text, and a value belongs in the
 * placeholders. A statement whose shape varies is written as several constants.
 */
final class PreparedSqlSniff implements Sniff
{
    private const METHODS = ['column', 'rows', 'row', 'execute'];

    private const CONSTANT_PARTS = [
        T_STRING, T_NS_SEPARATOR, T_DOUBLE_COLON, T_SELF, T_STATIC, T_PARENT,
        T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE,
    ];

    /**
     * @return list<int|string>
     */
    public function register(): array
    {
        return [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR];
    }

    /**
     * @param int $stackPtr
     */
    public function process(File $phpcsFile, $stackPtr): void
    {
        $tokens = $phpcsFile->getTokens();
        $name = $phpcsFile->findNext(Tokens::$emptyTokens, $stackPtr + 1, null, true);

        if ($name === false || $tokens[$name]['code'] !== T_STRING
            || !in_array(strtolower($tokens[$name]['content']), self::METHODS, true)) {
            return;
        }

        if (!$this->isDatabase($phpcsFile, $stackPtr)) {
            return;
        }

        $open = $phpcsFile->findNext(Tokens::$emptyTokens, $name + 1, null, true);

        if ($open === false || $tokens[$open]['code'] !== T_OPEN_PARENTHESIS) {
            return;
        }

        if (!$this->isFixed($phpcsFile, $open)) {
            $phpcsFile->addError(
                'The SQL given to Database::%s() must be one single-quoted literal or one constant; '
                . 'pass values as placeholders arguments, never inside the statement text.',
                $name,
                'NotLiteral',
                [$tokens[$name]['content']],
            );
        }
    }

    /**
     * Whether the call's receiver is the Database port: a variable or property named
     * database, or $this inside a class that implements Database. Other objects have
     * an execute() or a row() of their own, and those are not this gate's business.
     */
    private function isDatabase(File $phpcsFile, int $operator): bool
    {
        $tokens = $phpcsFile->getTokens();
        $receiver = $phpcsFile->findPrevious(Tokens::$emptyTokens, $operator - 1, null, true);

        if ($receiver === false) {
            return false;
        }

        if ($tokens[$receiver]['code'] === T_VARIABLE && $tokens[$receiver]['content'] === '$this') {
            $class = $phpcsFile->getCondition($receiver, T_CLASS);

            if ($class === false) {
                return false;
            }

            foreach ((array) $phpcsFile->findImplementedInterfaceNames($class) as $interface) {
                if (str_ends_with((string) $interface, 'Database')) {
                    return true;
                }
            }

            return false;
        }

        return in_array(strtolower($tokens[$receiver]['content']), ['$database', 'database'], true);
    }

    private function isFixed(File $phpcsFile, int $open): bool
    {
        $tokens = $phpcsFile->getTokens();
        $argument = [];

        for ($i = $open + 1; $i < $tokens[$open]['parenthesis_closer']; ++$i) {
            if (isset(Tokens::$emptyTokens[$tokens[$i]['code']])) {
                continue;
            }

            if ($tokens[$i]['code'] === T_COMMA) {
                break;
            }

            $argument[] = $tokens[$i];
        }

        if (count($argument) === 1 && $argument[0]['code'] === T_CONSTANT_ENCAPSED_STRING) {
            return str_starts_with($argument[0]['content'], "'");
        }

        return $this->isConstant($argument);
    }

    /**
     * @param list<array<string, mixed>> $argument
     */
    private function isConstant(array $argument): bool
    {
        if ($argument === []) {
            return false;
        }

        foreach ($argument as $token) {
            if (!in_array($token['code'], self::CONSTANT_PARTS, true)) {
                return false;
            }
        }

        // A constant ends in a name, so a trailing :: or \ is not a reference.
        return in_array(end($argument)['code'], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true);
    }
}
