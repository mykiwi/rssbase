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
          playwright-browsers
          docker-image-dev
          app
          docker-image-prod
          ;
      };

      devShells.${system} = {
        default = pkgs.mkShellNoCC {
          packages = [
            php-dev
            php-dev.packages.composer
            php-dev.packages.castor
            frankenphp
            mago
            igor
            symfony-lsp
            flarectl
            pins.nodejs_26
            pkgs.jq
            pkgs.gnumake
            pkgs.skopeo
            pkgs.cachix
            pkgs.tailwindcss_4
            shortcuts
          ];

          # castor comes from this flake (ADR-0002): its own check for a newer release could only suggest a self-update.
          env.CASTOR_DISABLE_VERSION_CHECK = "1";
          # The binary the Tailwind bundle downloads cannot start on NixOS, the image of the CI.
          env.TAILWIND_BINARY = pkgs.lib.getExe pkgs.tailwindcss_4;
          # Playwright checks the libraries of its browser with ldconfig, which NixOS lacks: the Nix build of
          # infra/packages/playwright-browsers.nix links them.
          env.PLAYWRIGHT_SKIP_VALIDATE_HOST_REQUIREMENTS = "1";
        };

        # What castor prod:deploy needs besides the Nix and the Git of the machine, for the CI that skips the QA
        # of a tree already tested: the default shell would download 290 MB more (Node.js, Mago, Cachix...) that
        # the deploy never runs. The build of the image brings its own tools.
        deploy = pkgs.mkShellNoCC {
          packages = [
            php-dev.packages.castor
            pkgs.skopeo
          ];

          env.CASTOR_DISABLE_VERSION_CHECK = "1";
        };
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
          ;
      };
    };
}
