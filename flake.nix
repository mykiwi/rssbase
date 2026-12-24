{
  description = "RssBase, an RSS reader built on AT Protocol";

  inputs.multiverse.url = "github:fzakaria/nixpkgs-multiverse";

  outputs =
    { self, multiverse, ... }:
    let
      system = "x86_64-linux";
      mv = multiverse.multiverse.${system};

      pkgs = mv.at "2026-12-01";
      pins = mv.solvePins {
        # Only the recipe: infra/packages/php.nix names the release that it builds.
        php86 = "8.6.0";
        nodejs_26 = "26.14.0";
      };

      php = import ./infra/packages/php.nix {
        inherit (pins) php86;
        icu = pkgs.icu79;
      };
      turbocov = pkgs.callPackage ./infra/packages/turbocov.nix { inherit php; };
      # The PHP of the dev shell. turbocov stays off, so that no process of the shell differs from production, but
      # loaded: Composer refuses to install shipmonk/turbocov-phpunit without it. castor qa:coverage turns it on.
      # cache:clear rewrites the metadata of the container of the previous cache in memory, which passes 128M since
      # EasyAdmin; production only warms an empty cache up.
      php-dev = php.buildEnv {
        extensions = { enabled, ... }: enabled ++ [ turbocov ];
        extraConfig = ''
          turbocov.enabled = 0
          memory_limit = 256M
        '';
      };
      frankenphp = pkgs.callPackage ./infra/packages/frankenphp.nix { inherit php; };
      mago = pkgs.callPackage ./infra/packages/mago.nix { };
      igor = pkgs.callPackage ./infra/packages/igor.nix { };
      symfony-lsp = pkgs.callPackage ./infra/packages/symfony-lsp.nix { };
      flarectl = pkgs.callPackage ./infra/packages/flarectl.nix { };
      ember = pkgs.callPackage ./infra/packages/ember.nix { };
      tangled = pkgs.callPackage ./infra/packages/tangled.nix { };
      playwright-browsers = pkgs.callPackage ./infra/packages/playwright-browsers.nix { };
      docker-image-dev = pkgs.callPackage ./infra/packages/docker-image-dev.nix { inherit frankenphp; };
      # The commit the application is built from, marked "-dirty" when the tree has uncommitted changes.
      tag = self.shortRev or self.dirtyShortRev or "unversioned";
      app = pkgs.callPackage ./infra/packages/app.nix {
        inherit php;
        version = tag;
      };
      docker-image-prod = pkgs.callPackage ./infra/packages/docker-image-prod.nix {
        inherit
          php
          frankenphp
          ember
          app
          tag
          ;
      };

      shortcuts = pkgs.runCommand "shortcuts" { } ''
        mkdir -p $out/bin
        ln -s ${php-dev.packages.castor}/bin/castor $out/bin/cas
        ln -s ${mago}/bin/mago $out/bin/mag
        ln -s ${frankenphp}/bin/frankenphp $out/bin/fra
      '';
    in
    {
      packages.${system} = {
        inherit
          php
          turbocov
          frankenphp
          mago
          igor
          symfony-lsp
          flarectl
          ember
          tangled
          playwright-browsers
          docker-image-dev
          app
          docker-image-prod
          ;
      };

      devShells.${system} =
        let
          shell =
            packages: env:
            pkgs.mkShellNoCC {
              inherit packages;
              # castor comes from this flake (ADR-0002): its own check for a newer release could only suggest a self-update.
              env = {
                CASTOR_DISABLE_VERSION_CHECK = "1";
              }
              // env;
            };

          # castor deps:fix: Composer, and for an update, the nix build of the downloads of app.nix.
          audit = [
            php-dev
            php-dev.packages.composer
            php-dev.packages.castor
          ];
          # castor runtime:update checks the signature of the tarball of PHP with sqv: 2 MB more to download in the
          # shell of the audit, where gnupg brings 14.
          runtime = [ pkgs.sequoia-sqv ];
          # castor qa: app/Makefile, the server of Playwright that npm installs, the linters and the stylesheet
          # besides. The e2e suite runs in the kernel of the tests, without FrankenPHP.
          qa = audit ++ [
            pkgs.gnumake
            pins.nodejs_26
            mago
            igor
            symfony-lsp
            pkgs.tailwindcss_4
          ];
          qaEnv = {
            # The binary the Tailwind bundle downloads cannot start on NixOS, the image of the CI.
            TAILWIND_BINARY = pkgs.lib.getExe pkgs.tailwindcss_4;
            # Playwright checks the libraries of its browser with ldconfig, which NixOS lacks: the Nix build of
            # infra/packages/playwright-browsers.nix links them.
            PLAYWRIGHT_SKIP_VALIDATE_HOST_REQUIREMENTS = "1";
          };
        in
        {
          default = shell (
            qa
            ++ runtime
            ++ [
              frankenphp
              flarectl
              tangled
              pkgs.jq
              pkgs.skopeo
              pkgs.cachix
              shortcuts
            ]
          ) qaEnv;

          # The shells of the CI hold only what their castor task runs, besides the Nix and the Git of the VM:
          # each package of the dev shell that a step never runs is a download of each run.
          ci-qa = shell qa qaEnv;
          ci-audit = shell (audit ++ runtime) { };
          # castor prod:deploy: the build of the image brings its own tools.
          ci-deploy = shell [
            php-dev.packages.castor
            pkgs.skopeo
          ] { };
        };

      checks.${system} = {
        inherit
          php
          turbocov
          frankenphp
          mago
          igor
          symfony-lsp
          flarectl
          ember
          tangled
          ;
      };
    };
}
