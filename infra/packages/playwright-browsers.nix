# The browsers of the e2e suite, as PLAYWRIGHT_BROWSERS_PATH. The ones Playwright downloads cannot start on NixOS, the
# image of the CI, and nixpkgs' playwright-driver lags behind the Playwright that playwright-php locks. Only the headless
# shell is needed: the suite launches Chromium headless.
#
# castor prod:hashes copies the revision of that Playwright into playwright-browsers.json, then the hash of its download.
{
  lib,
  path,
  callPackage,
  fetchzip,
  linkFarm,
  stdenv,
}:
let
  inherit (lib.importJSON ./playwright-browsers.json) revision browserVersion hash;

  recipes = "${path}/pkgs/development/web/playwright";
  inherit (stdenv.hostPlatform) system;
  download =
    (import "${recipes}/browser-downloads.nix" {
      name = "chromium-headless-shell";
      inherit revision browserVersion;
    }).${system};

  # nixpkgs' recipe patches the binary for NixOS, but pins the hash of its own revision.
  chromium-headless-shell =
    (callPackage "${recipes}/chromium-headless-shell.nix" {
      inherit revision browserVersion system;
      throwSystem = throw "Unsupported system: ${system}";
    }).overrideAttrs
      {
        src = fetchzip {
          # With the revision in the name, a new revision is downloaded and fails on the old hash, instead
          # of Nix reusing the store path of the old download that this hash names.
          name = "chromium-headless-shell-${revision}";
          inherit (download) url stripRoot;
          inherit hash;
        };
      };
in
linkFarm "playwright-browsers" { "chromium_headless_shell-${revision}" = chromium-headless-shell; }
