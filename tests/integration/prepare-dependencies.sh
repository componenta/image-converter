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
pin gd-image-processor 1e86adbbce0376661992355b1c3c8e5b1ca0538d
pin image-metadata 340b02c2d8273b8166172ea13ada05e782e99388
pin mime-type 58713e32641f522412ac6070a6d78e814f8cbcba
pin file-reader 95dd849ae8a775a8e39b35518d9d217f8f01b163
pin resource-stream-reader bb94497db123d916ca1631c9ea18f802d083f87e
pin stream-reader c5b2ba2debbc769d415ed1da000f0aed2c0bafd2
pin mimetype-detector 676e9b522e89be25b605836202fc7df1fe6129fb

php -r '
    $path = "composer.json";
    $manifest = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
    $repositories = [];
    foreach ([
        "image-processing" => "1.0.0",
        "gd-image-processor" => "1.0.0",
        "image-metadata" => "1.0.0",
        "mime-type" => "1.0.0",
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
