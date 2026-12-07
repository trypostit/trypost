#!/bin/sh

passport_key_error() {
    printf '[entrypoint] %s\n' "$1" >&2
    exit 1
}

if [ -n "${PASSPORT_PRIVATE_KEY:-}" ] && [ -n "${PASSPORT_PUBLIC_KEY:-}" ]; then
    echo "[entrypoint] using Passport keys from environment"
elif [ -n "${PASSPORT_PRIVATE_KEY:-}" ] || [ -n "${PASSPORT_PUBLIC_KEY:-}" ]; then
    passport_key_error "Set both PASSPORT_PRIVATE_KEY and PASSPORT_PUBLIC_KEY, or leave both unset."
else
    passport_dir="${TRYPOST_PASSPORT_KEY_DIR:-storage/app/passport}"
    legacy_dir=storage/app/.railway/passport
    # Keep signing keys from existing installations of the Railway wrapper.
    if [ -z "${TRYPOST_PASSPORT_KEY_DIR:-}" ] &&
        [ ! -e "$passport_dir/oauth-private.key" ] &&
        [ ! -e "$passport_dir/oauth-public.key" ] &&
        { [ -e "$legacy_dir/oauth-private.key" ] || [ -e "$legacy_dir/oauth-public.key" ]; }; then
        passport_dir="$legacy_dir"
    fi

    passport_private="$passport_dir/oauth-private.key"
    passport_public="$passport_dir/oauth-public.key"
    if [ ! -e "$passport_private" ] && [ ! -L "$passport_private" ]; then
        if [ -e "$passport_public" ] || [ -L "$passport_public" ]; then
            passport_key_error "Passport private key missing in $passport_dir. Restore it before starting."
        fi
        echo "[entrypoint] generating Passport keys in $passport_dir (keep this directory on a persistent volume)"
        mkdir -p "$passport_dir"
        (umask 077 && openssl genrsa -out "$passport_private.tmp" 4096)
        mv "$passport_private.tmp" "$passport_private"
    fi

    # The private key is the source of truth, even after a partial write.
    PASSPORT_PUBLIC_KEY="$(openssl rsa -in "$passport_private" -passin pass: -pubout 2>/dev/null)" ||
        passport_key_error "Invalid Passport private key in $passport_dir. Restore it before starting."
    if [ ! -f "$passport_public" ] || [ "$(cat "$passport_public")" != "$PASSPORT_PUBLIC_KEY" ]; then
        printf '%s\n' "$PASSPORT_PUBLIC_KEY" > "$passport_public.tmp"
        mv "$passport_public.tmp" "$passport_public"
    fi
    PASSPORT_PRIVATE_KEY="$(cat "$passport_private")"
    export PASSPORT_PRIVATE_KEY PASSPORT_PUBLIC_KEY
fi
