<?php

declare(strict_types=1);

/**
 * Stand-in for WordPress's database class, so the adapter can be tested without
 * WordPress. It answers from values a test sets and records every call.
 */
if (!class_exists('wpdb')) {
    class wpdb
    {
        public string $last_error = '';

        public string $blogPrefix = 'wp_';

        public string $charsetCollate = 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci';

        public ?string $varResult = null;

        /** @var array<int, mixed> */
        public array $colResult = [];

        public int|bool $queryResult = 0;

        public bool $prepareFails = false;

        /** @var list<string> */
        public array $queries = [];

        public function get_blog_prefix(): string
        {
            return $this->blogPrefix;
        }

        public function get_charset_collate(): string
        {
            return $this->charsetCollate;
        }

        public function esc_like(string $text): string
        {
            return addcslashes($text, '_%\\');
        }

        public function prepare(string $query, mixed ...$args): ?string
        {
            if ($this->prepareFails) {
                return null;
            }

            return $query . ' /* ' . implode('|', array_map(static fn (mixed $arg): string => is_scalar($arg) ? (string) $arg : '', $args)) . ' */';
        }

        public function get_var(string $query): ?string
        {
            $this->queries[] = $query;

            return $this->varResult;
        }

        /**
         * @return array<int, mixed>
         */
        public function get_col(string $query): array
        {
            $this->queries[] = $query;

            return $this->colResult;
        }

        public function query(string $query): int|bool
        {
            $this->queries[] = $query;

            return $this->queryResult;
        }
    }
}
