#!/bin/sh
set -eu
export DEBIAN_FRONTEND=noninteractive
extension_dir=$(mktemp -d)
cd "$extension_dir"
for package do
    extension=""
    if curl -fsSL --retry 3 --proto =https --proto-redir =https "https://repo.packagist.org/p2/$package.json" -o package.json; then
        extension=$(php -r '$data = json_decode(file_get_contents("package.json"), true, 512, JSON_THROW_ON_ERROR); echo $data["packages"][$argv[1]][0]["php-ext"]["extension-name"] ?? "";' "$package") || extension=""
    fi
    case "$extension" in
        ""|*[!a-zA-Z0-9_]*) ;;
        *)
            echo "Installing PHP extension $package ($extension) with install-php-extensions"
            if install-php-extensions "$extension"; then
                continue
            fi
            echo "install-php-extensions could not install $package; falling back to PIE"
            ;;
    esac
    apt-get update
    apt-get install -y --no-install-recommends autoconf automake g++ gcc libc6-dev libtool make pkg-config unzip
    if [ ! -f pie.phar ]; then
        curl -fsSL --retry 3 --proto =https --proto-redir =https -o pie.phar https://github.com/php/pie/releases/download/1.6.1/pie.phar
        printf "%s  pie.phar\n" e99400532e25cd3b65cb7b6688df93c9296a689f01bb0a4471869a3cbbac83ba | sha256sum -c -
    fi
    echo "Installing PHP extension $package with PIE"
    php pie.phar install --no-interaction --no-cache --auto-install-system-dependencies -- "$package"
done
cd /
rm -rf "$extension_dir" /var/lib/apt/lists/*
