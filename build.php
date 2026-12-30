<?php

/**
 * Builds the site in site/ from the GitHub releases of the repositories in tweaks.txt.
 *
 * Any problem stops the build, so that the working site stays up.
 */

const NAME = 'Vusys';
const SITE = __DIR__ . '/site';
$url = rtrim(getenv('SITE_URL') ?: 'http://vusys.github.io/cydia', '/');

set_error_handler(fn ($level, $message, $file, $line) => throw new ErrorException($message, 0, $level, $file, $line));

function run(string ...$command): string
{
    exec(implode(' ', array_map(escapeshellarg(...), $command)), $lines, $status);
    if ($status !== 0) {
        throw new RuntimeException("$command[0] failed: " . implode(' ', $command));
    }

    return implode("\n", $lines) . "\n";
}

function github(string $path, string ...$options): mixed
{
    return json_decode(run('gh', 'api', $path, ...$options), flags: JSON_THROW_ON_ERROR);
}

function e(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES);
}

function page(string $title, string $body, string $back = ''): string
{
    $title = e($title);

    return <<<HTML
        <!DOCTYPE html>
        <html>
        <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1">
        <title>$title</title>
        <link rel="stylesheet" href="style.css">
        <link rel="apple-touch-icon" href="CydiaIcon.png">
        </head>
        <body>
        <div class="bar">$back<h1>$title</h1></div>
        $body
        </body>
        </html>

        HTML;
}

/** A release's notes as HTML, without the changelog link that GitHub adds. */
function notes(string $repo, ?string $markdown): string
{
    $markdown = trim(preg_replace('/^\*\*Full Changelog\*\*.*$/m', '', $markdown ?? ''));

    return $markdown === '' ? '' : run('gh', 'api', 'markdown', '-f', "text=$markdown", '-f', 'mode=gfm', '-f', "context=$repo");
}

run('rm', '-rf', SITE);
mkdir(SITE . '/debs', recursive: true);
foreach (glob(__DIR__ . '/assets/*') as $asset) {
    copy($asset, SITE . '/' . basename($asset));
}

$list = '';
$extra = '';
foreach (file(__DIR__ . '/tweaks.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $repo) {
    $versions = '';
    $newest = null;
    foreach (github("repos/$repo/releases?per_page=100") as $release) {
        $debs = array_filter($release->assets, fn ($asset) => str_ends_with($asset->name, '.deb'));
        if ($release->draft || $release->prerelease || !$debs) {
            continue;
        }
        foreach ($debs as $asset) {
            $file = SITE . '/debs/' . basename($asset->name);
            run('curl', '-sSfL', '--retry', '3', '-o', $file, $asset->browser_download_url);
            if ($asset->digest !== 'sha256:' . hash_file('sha256', $file)) {
                throw new RuntimeException("$asset->name isn't the file that was released");
            }
            // Releases come newest first.
            $newest ??= $file;
        }
        $version = e(ltrim($release->tag_name, 'v'));
        $date = date('j F Y', strtotime($release->published_at));
        $versions .= "<h2>$version <small>$date</small></h2>\n";
        $html = notes($repo, $release->body);
        $versions .= $html === '' ? '' : "<div class=\"group notes\">$html</div>\n";
    }
    if (!$newest) {
        throw new RuntimeException("$repo has no released packages");
    }

    $package = trim(run('dpkg-deb', '-f', $newest, 'Package'));
    $name = trim(run('dpkg-deb', '-f', $newest, 'Name'));
    $version = trim(run('dpkg-deb', '-f', $newest, 'Version'));
    $description = trim(run('dpkg-deb', '-f', $newest, 'Description'));
    $extra .= "$package Depiction $url/$package.html\n$package Homepage https://github.com/$repo\n";

    $list .= '<li class="plain"><a href="' . e($package) . '.html"><strong>' . e($name) . '</strong><small>'
        . e($version) . '</small></a></li>' . "\n";
    $body = '<p class="about">' . e($description) . "</p>\n<ul class=\"group\"><li class=\"plain\">"
        . '<a href="https://github.com/' . e($repo) . '"><b>Source code on GitHub</b></a></li></ul>' . "\n$versions";
    file_put_contents(SITE . "/$package.html", page($name, $body, '<a class="back" href="./">All tweaks</a>'));
}

$add = '<li class="plain">Add this source in Cydia:<br><b>' . e($url) . '</b></li>';
file_put_contents(SITE . '/index.html', page(NAME, "<h2>Tweaks for iOS 6</h2>\n<ul class=\"group\">\n$add\n$list</ul>"));

// The Cydia source. Every version is listed, so that Cydia can downgrade.
$extraFile = tempnam(sys_get_temp_dir(), 'extra');
file_put_contents($extraFile, $extra);
chdir(SITE);
$packages = run('dpkg-scanpackages', '--multiversion', '--extra-override', $extraFile, 'debs');
unlink($extraFile);
file_put_contents('Packages', $packages);
file_put_contents('Packages.gz', gzencode($packages, 9));
run('bzip2', '-9k', 'Packages');
file_put_contents('Release', 'Origin: ' . NAME . "\nLabel: " . NAME . "\nSuite: stable\nVersion: 1.0\nCodename: ios\n"
    . "Architectures: iphoneos-arm\nComponents: main\nDescription: Tweaks for iOS 6\n");
