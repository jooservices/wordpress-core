<?php

declare(strict_types=1);

/**
 * Downloads one pinned plugin zip and extracts it into the site's plugin directory.
 *
 * The compose wp-cli image runs as uid 82. The site image owns wp-content as uid 33,
 * so wp plugin install cannot create wp-content/upgrade. This script runs as the
 * site's www-data and uses the zip extension, which that image has.
 *
 * Usage: php install-plugin.php <https-url> <destination-dir> <main-file>
 * Prints the Version header from the extracted main file.
 */

const DOWNLOAD_LIMIT = 100_000_000;
const UNCOMPRESSED_LIMIT = 512_000_000;

$url = $argv[1] ?? '';
$destination = $argv[2] ?? '';
$main = $argv[3] ?? '';

if (!str_starts_with($url, 'https://downloads.wordpress.org/plugin/') || !str_ends_with($url, '.zip')) {
    fail('url must be a downloads.wordpress.org plugin zip');
}

if ($destination === '' || $main === '' || str_contains($main, '..') || str_starts_with($main, '/')) {
    fail('destination directory and a relative main file are required');
}

if (!class_exists(ZipArchive::class)) {
    fail('the zip extension is required');
}

if (!is_dir($destination) && !mkdir($destination, 0755, true)) {
    fail('could not create ' . $destination);
}

$root = realpath($destination);

if ($root === false) {
    fail('could not resolve ' . $destination);
}

$zipPath = tempnam(sys_get_temp_dir(), 'joos-plugin-');

if ($zipPath === false) {
    fail('could not create a temporary file');
}

try {
    download($url, $zipPath);
    extractZip($zipPath, $root);
} finally {
    if (is_file($zipPath)) {
        unlink($zipPath);
    }
}

$mainPath = $root . '/' . $main;

if (!is_file($mainPath)) {
    fail('extracted tree has no ' . $main);
}

$header = file_get_contents($mainPath, false, null, 0, 8192);

if ($header === false || !preg_match('/^[\t ]*\*?[\t ]*Version:[\t ]*([^\r\n]+)/mi', $header, $matches)) {
    fail('Version header is missing from ' . $main);
}

echo trim($matches[1]), "\n";

function download(string $url, string $path): void
{
    $output = fopen($path, 'wb');

    if ($output === false) {
        fail('could not open ' . $path);
    }

    if (function_exists('curl_init')) {
        $curl = curl_init($url);

        if ($curl === false) {
            fclose($output);
            fail('could not start the download');
        }

        curl_setopt_array($curl, [
            CURLOPT_FILE => $output,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_FAILONERROR => true,
            CURLOPT_TIMEOUT => 180,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_NOPROGRESS => false,
            CURLOPT_PROGRESSFUNCTION => static function (
                $curl,
                float $total,
                float $downloaded,
                float $uploadTotal,
                float $uploaded,
            ): int {
                unset($curl, $uploadTotal, $uploaded);

                if ($downloaded > DOWNLOAD_LIMIT || $total > DOWNLOAD_LIMIT) {
                    return 1;
                }

                return 0;
            },
        ]);
        $ok = curl_exec($curl);
        $error = curl_error($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);
        fclose($output);

        if ($ok !== true) {
            fail('download failed (' . $status . '): ' . $error);
        }

        return;
    }

    $remote = fopen($url, 'rb', false, stream_context_create([
        'http' => ['timeout' => 180, 'follow_location' => 1],
    ]));

    if ($remote === false) {
        fclose($output);
        fail('download failed');
    }

    $copied = stream_copy_to_stream($remote, $output, DOWNLOAD_LIMIT + 1);
    fclose($remote);
    fclose($output);

    if ($copied === false || $copied > DOWNLOAD_LIMIT) {
        fail('download exceeded the size limit');
    }
}

function extractZip(string $zipPath, string $root): void
{
    $zip = new ZipArchive();
    $opened = $zip->open($zipPath);

    if ($opened !== true) {
        fail('could not open the zip (' . $opened . ')');
    }

    $bytes = 0;
    $files = 0;

    try {
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $name = $zip->getNameIndex($index);

            if (!is_string($name) || str_contains($name, "\0")) {
                fail('the zip contains an unusable entry name');
            }

            $relative = str_replace('\\', '/', $name);

            if ($relative === '' || str_starts_with($relative, '/') || preg_match('#(^|/)\.\.(/|$)#', $relative) === 1) {
                fail('refusing zip entry ' . $name);
            }

            $target = $root . '/' . $relative;

            if (str_ends_with($relative, '/')) {
                if (!is_dir($target) && !mkdir($target, 0755, true)) {
                    fail('could not create ' . $relative);
                }

                continue;
            }

            $parent = dirname($target);

            if (!is_dir($parent) && !mkdir($parent, 0755, true)) {
                fail('could not create the parent of ' . $relative);
            }

            $stat = $zip->statIndex($index);
            $size = is_array($stat) ? (int) $stat['size'] : 0;
            $bytes += $size;

            if ($bytes > UNCOMPRESSED_LIMIT) {
                fail('the zip expands past the size limit');
            }

            $input = $zip->getStream($name);

            if ($input === false) {
                fail('could not read ' . $relative);
            }

            $output = fopen($target, 'wb');

            if ($output === false) {
                fclose($input);
                fail('could not write ' . $relative);
            }

            stream_copy_to_stream($input, $output);
            fclose($input);
            fclose($output);
            $files++;
        }
    } finally {
        $zip->close();
    }

    fwrite(STDERR, "install-plugin: extracted {$files} file(s)\n");
}

function fail(string $message): never
{
    fwrite(STDERR, 'install-plugin: ' . $message . "\n");
    exit(1);
}
