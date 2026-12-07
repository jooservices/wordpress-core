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
    /**
     * Whether the call is on the Database port.
     *
     * The receiver is judged by its declared type, not by what it is called: a
     * repository that names its port $db or $connection must be gated exactly like one
     * that names it $database, or the gate only works for code that already followed a
     * convention. $this counts inside a class that implements the port, because that
     * class is the port.
     */
    private function isDatabase(File $phpcsFile, int $operator): bool
    {
        $tokens = $phpcsFile->getTokens();
        $receiver = $phpcsFile->findPrevious(Tokens::$emptyTokens, $operator - 1, null, true);

        if ($receiver === false) {
            return false;
        }

        if ($tokens[$receiver]['code'] === T_VARIABLE && $tokens[$receiver]['content'] === '$this') {
            return $this->classIsDatabase($phpcsFile, $receiver);
        }

        $before = $phpcsFile->findPrevious(Tokens::$emptyTokens, $receiver - 1, null, true);
        $named = $tokens[$receiver]['code'] === T_VARIABLE
            || ($before !== false && $tokens[$before]['code'] === T_OBJECT_OPERATOR
                && $tokens[$receiver]['code'] === T_STRING);

        if (!$named) {
            return false;
        }

        $name = ltrim($tokens[$receiver]['content'], '$');

        // Either the declaration says it is the port, or the name does. The name alone
        // was the whole rule once, which gated only code that had already followed the
        // convention; the type covers a port called anything, and keeping both means a
        // file that declares no type is still judged.
        return $this->declaredType($phpcsFile, $receiver, '$' . $name)
            || in_array(strtolower($name), ['database', 'db'], true);
    }

    /**
     * Whether the class around the given token implements the Database port.
     */
    private function classIsDatabase(File $phpcsFile, int $inside): bool
    {
        $class = $phpcsFile->getCondition($inside, T_CLASS);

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

    /**
     * Whether a name of that spelling is declared in this file with the Database type.
     *
     * A sniff cannot resolve types, so this reads the declarations the file itself
     * carries: a promoted or ordinary property, or a parameter. A name declared Database
     * anywhere in the file is treated as the port wherever it is called, which errs
     * towards gating rather than towards missing a statement.
     */
    private function declaredType(File $phpcsFile, int $before, string $name): bool
    {
        $tokens = $phpcsFile->getTokens();

        for ($i = 0; $i < $before; ++$i) {
            if ($tokens[$i]['code'] !== T_VARIABLE || $tokens[$i]['content'] !== $name) {
                continue;
            }

            $type = $phpcsFile->findPrevious(Tokens::$emptyTokens, $i - 1, null, true);

            if (
                $type !== false
                && in_array($tokens[$type]['code'], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true)
                && str_ends_with($tokens[$type]['content'], 'Database')
            ) {
                return true;
            }
        }

        return false;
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
