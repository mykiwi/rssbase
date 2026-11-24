#!/usr/bin/env bash
# Names the binary cache of the project in the configuration of the Nix daemon, once per machine: nix develop
# then downloads the project's builds of PHP and FrankenPHP instead of compiling them. --revert removes it.
# The script owns two lines of that file, whole: it adds the missing ones and removes no other, so running it
# again changes nothing and --revert gives the file back as it was.
# A script and not a castor task: castor comes from the dev shell, which compiles PHP when the cache is missing.
# Not a nixConfig of the flake either: the daemon takes a cache from a flake only for one of its trusted-users.
set -euo pipefail

substituter='https://rssbase.cachix.org'
public_key='rssbase.cachix.org-1:M6FSdZTOB35gaghrEhEML1s8n1jsH3hCKIXo/CcWEGc='
lines=(
    "extra-substituters = $substituter"
    "extra-trusted-public-keys = $public_key"
)

case "${1:-}" in
    '') action=add ;;
    --revert) action=remove ;;
    *)
        echo "Usage: $0 [--revert]" >&2
        exit 2
        ;;
esac

if [ -e /etc/NIXOS ]; then
    # /etc/nix/nix.conf is generated there, and read-only.
    if [ "$action" = add ]; then
        echo 'On NixOS, add this to the configuration of the system, then rebuild it:'
    else
        echo 'On NixOS, remove this from the configuration of the system, then rebuild it:'
    fi >&2
    cat >&2 <<EOF

nix.settings = {
  extra-substituters = [ "$substituter" ];
  extra-trusted-public-keys = [ "$public_key" ];
};
EOF
    exit 1
fi

# Determinate Nix overwrites nix.conf, and includes from it the file it leaves to the user.
if grep -qsx '!include nix.custom.conf' /etc/nix/nix.conf; then
    file=/etc/nix/nix.custom.conf
else
    file=/etc/nix/nix.conf
fi

if [ "$action" = add ]; then
    missing=()
    for line in "${lines[@]}"; do
        grep -qsxF "$line" "$file" || missing+=("$line")
    done
    if [ ${#missing[@]} -eq 0 ]; then
        echo "$file already names $substituter."
        exit 0
    fi

    echo "Adding $substituter to $file, then restarting the Nix daemon."
    # Without a final newline, the first line would join the last one of the file.
    [ -z "$(tail -c1 "$file" 2>/dev/null)" ] || echo | sudo tee -a "$file" >/dev/null
    printf '%s\n' "${missing[@]}" | sudo tee -a "$file" >/dev/null
else
    if ! grep -qsxF -e "${lines[0]}" -e "${lines[1]}" "$file"; then
        echo "$file holds no line of this script."
        exit 0
    fi

    echo "Removing $substituter from $file, then restarting the Nix daemon."
    for line in "${lines[@]}"; do
        # The dots escaped: the only characters of these lines that sed reads as a pattern.
        sudo sed -i "\|^${line//./\\.}\$|d" "$file"
    done
fi

sudo systemctl restart nix-daemon

if [ "$action" = remove ]; then
    echo 'Done.'
elif nix config show substituters | grep -qF "$substituter"; then
    echo "Done: nix develop now downloads from $substituter."
else
    echo "Nix does not list $substituter: check $file." >&2
    exit 1
fi
