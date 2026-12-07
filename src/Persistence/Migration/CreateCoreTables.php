<?php

declare(strict_types=1);

namespace JOOservices\Core\Persistence\Migration;

use JOOservices\Core\Persistence\Database;

/**
 * The first Core migration: the six tables every module relies on.
 *
 * No foreign key is declared. The statements follow the layout dbDelta parses:
 * one definition per line, two spaces after PRIMARY KEY, every index named.
 */
final class CreateCoreTables implements Migration
{
    public const ID = '2026120401_create_core_tables';

    public function id(): string
    {
        return self::ID;
    }

    public function up(Database $database): void
    {
        $charset = $database->charsetCollate();

        foreach ($this->definitions() as $logical => $columns) {
            $database->applySchema(
                'CREATE TABLE ' . $database->table($logical) . " (\n"
                . $columns
                . "\n) ENGINE=InnoDB " . $charset . ';',
            );
        }
    }

    /**
     * @return array<string, string> logical table name => column and index lines
     */
    private function definitions(): array
    {
        return [
            CoreTables::JOBS => <<<'SQL'
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                kind varchar(100) NOT NULL,
                payload longtext NOT NULL,
                status varchar(20) NOT NULL DEFAULT 'pending',
                attempts int(10) unsigned NOT NULL DEFAULT 0,
                run_after datetime NOT NULL,
                lease_owner varchar(64) DEFAULT NULL,
                lease_until datetime DEFAULT NULL,
                idempotency_key varchar(191) DEFAULT NULL,
                last_error text DEFAULT NULL,
                created_at datetime NOT NULL,
                updated_at datetime NOT NULL,
                PRIMARY KEY  (id),
                KEY claim (status,run_after,lease_until),
                KEY idempotency_key (idempotency_key)
                SQL,
            CoreTables::AUDIT => <<<'SQL'
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                actor varchar(191) NOT NULL,
                capability varchar(191) NOT NULL,
                result varchar(32) NOT NULL,
                request_id varchar(64) NOT NULL,
                duration_ms int(10) unsigned NOT NULL DEFAULT 0,
                context longtext DEFAULT NULL,
                created_at datetime NOT NULL,
                PRIMARY KEY  (id),
                KEY created_at (created_at),
                KEY capability (capability,created_at),
                KEY request_id (request_id)
                SQL,
            CoreTables::TOKENS => <<<'SQL'
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                token_hash char(64) NOT NULL,
                label varchar(191) NOT NULL,
                account_id bigint(20) unsigned NOT NULL,
                scopes text NOT NULL,
                expires_at datetime DEFAULT NULL,
                last_used_at datetime DEFAULT NULL,
                revoked_at datetime DEFAULT NULL,
                created_at datetime NOT NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY token_hash (token_hash),
                KEY account_id (account_id)
                SQL,
            CoreTables::IDEMPOTENCY => <<<'SQL'
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                scope varchar(64) NOT NULL,
                idempotency_key varchar(128) NOT NULL,
                request_hash char(64) NOT NULL,
                response longtext DEFAULT NULL,
                status_code smallint(5) unsigned DEFAULT NULL,
                created_at datetime NOT NULL,
                expires_at datetime NOT NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY scope_key (scope,idempotency_key),
                KEY expires_at (expires_at)
                SQL,
            CoreTables::SCHEMA_VERSIONS => <<<'SQL'
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                owner varchar(64) NOT NULL,
                migration varchar(191) NOT NULL,
                applied_at datetime NOT NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY owner_migration (owner,migration)
                SQL,
            CoreTables::MODULE_STATE => <<<'SQL'
                module varchar(64) NOT NULL,
                state varchar(20) NOT NULL,
                version varchar(32) NOT NULL,
                message text DEFAULT NULL,
                updated_at datetime NOT NULL,
                PRIMARY KEY  (module)
                SQL,
        ];
    }
}
