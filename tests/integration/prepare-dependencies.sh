#!/usr/bin/env bash
set -euo pipefail

# Resolve real commit manifests rather than dev-main#SHA, which can use
# dependency metadata from the current branch head.
dependencies="$(mktemp -d)"
pin() {
    local package="$1" revision="$2" directory="$dependencies/$1"
    git init -q "$directory"
    git -C "$directory" remote add origin "https://github.com/componenta/$package.git"
    git -C "$directory" fetch --quiet --depth=1 --no-tags origin "$revision"
    git -C "$directory" checkout -q --detach FETCH_HEAD
    test "$(git -C "$directory" rev-parse HEAD)" = "$revision"
}
pin image-processing 9409be820da83ff2df9bc4ea07b8f1b1d904afde
pin gd-image-processor 2ac48c18aa1db164088569da4718f00996036868
pin file-reader 9f59d162ea56aad5a13c696ecb82d28dea6db148
pin resource-stream-reader f4d885bd7e58967e816959b69d9ff9b874f526b5
pin stream-reader a1ec0bc9cba4afdee9ad0592f5e663b399846736
pin mimetype-detector c1ccadf2d665a1cdead7d8c77e7cc6364e25b8be

php -r '
    $path = "composer.json";
    $manifest = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
    $repositories = [];
    foreach ([
        "image-processing" => "1.0.0",
        "gd-image-processor" => "1.0.0",
        "file-reader" => "1.0.0",
        "resource-stream-reader" => "1.0.0",
        "stream-reader" => "1.0.0",
        "mimetype-detector" => "3.0.0",
    ] as $name => $version) {
        $repositories[] = [
            "type" => "path",
            "url" => $argv[1] . "/" . $name,
            "options" => ["symlink" => true, "versions" => ["componenta/" . $name => $version]],
        ];
    }
    $manifest["repositories"] = [...$repositories, ...($manifest["repositories"] ?? [])];
    $manifest["require"]["componenta/gd-image-processor"] = "^1.0";
    unset($manifest["require-dev"]["componenta/gd-image-processor"]);
    ksort($manifest["require"]);
    $json = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL;
    if (file_put_contents($path, $json) !== strlen($json)) {
        throw new RuntimeException("Unable to prepare pinned dependencies.");
    }
' "$dependencies"
