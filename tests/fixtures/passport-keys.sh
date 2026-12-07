#!/bin/sh
set -eu

setup="$1"
scenario="$2"
cd "$3"
unset TRYPOST_PASSPORT_KEY_DIR PASSPORT_PRIVATE_KEY PASSPORT_PUBLIC_KEY
export TRYPOST_TARGET=production

default=storage/app/passport
legacy=storage/app/.railway/passport

case "$scenario" in
    explicit)
        export PASSPORT_PRIVATE_KEY=explicit-private PASSPORT_PUBLIC_KEY=explicit-public
        . "$setup"
        [ "$PASSPORT_PRIVATE_KEY" = explicit-private ]
        [ "$PASSPORT_PUBLIC_KEY" = explicit-public ]
        [ ! -e "$default" ]
        ;;
    partial)
        export PASSPORT_PRIVATE_KEY=explicit-private
        if ( . "$setup" ); then
            echo 'Partial environment pair was accepted' >&2
            exit 1
        fi
        [ ! -e "$default" ]
        ;;
    fresh)
        ( . "$setup" )
        [ -s "$default/oauth-private.key" ]
        cp "$default/oauth-private.key" original.key
        ( . "$setup" )
        cmp original.key "$default/oauth-private.key"
        ;;
    missing-public|mismatched-public|legacy)
        dir="$default"
        if [ "$scenario" = legacy ]; then
            dir="$legacy"
        fi
        mkdir -p "$dir"
        openssl genrsa -out "$dir/oauth-private.key" 2048 2>/dev/null
        cp "$dir/oauth-private.key" original.key
        openssl rsa -in original.key -pubout -out original.pub 2>/dev/null
        if [ "$scenario" = mismatched-public ]; then
            printf '%s\n' invalid > "$dir/oauth-public.key"
        fi
        . "$setup"
        cmp original.key "$dir/oauth-private.key"
        cmp original.pub "$dir/oauth-public.key"
        [ "$PASSPORT_PRIVATE_KEY" = "$(cat original.key)" ]
        [ "$PASSPORT_PUBLIC_KEY" = "$(cat original.pub)" ]
        if [ "$scenario" = legacy ]; then
            [ ! -e "$default" ]
        fi
        ;;
    missing-private|invalid-private)
        mkdir -p "$default"
        printf '%s\n' stale-public > "$default/oauth-public.key"
        if [ "$scenario" = invalid-private ]; then
            printf '%s\n' invalid > "$default/oauth-private.key"
        fi
        if ( . "$setup" ); then
            echo 'Missing or invalid private key was accepted' >&2
            exit 1
        fi
        ;;
    *)
        exit 2
        ;;
esac
