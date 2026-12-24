{ php86, icu }:

(php86.override {
  # The release of PHP and the hash of its tarball, which castor runtime:update moves to the last release of the
  # branch, on the recipe of php86 that flake.nix pins: the multiverse index ships a release days after php.net.
  version = "8.6.1";
  phpSrc = null;
  hash = "sha256-hS0O+YWhrslcicaL6cGgn3wNH4fxMFmEwEQdOgmLKAg=";

  # FrankenPHP embeds this build, so it must be thread-safe and loadable as a library.
  embedSupport = true;
  ztsSupport = true;
  zendSignalsSupport = false;
  zendMaxExecutionTimersSupport = true;

  cgiSupport = false;
  fpmSupport = false;
  phpdbgSupport = false;
}).withExtensions
  (
    { all, ... }:
    with all;
    [
      ctype
      # sentry/sentry sends its events with it.
      curl
      dom
      # symfony/ai-platform requires it.
      fileinfo
      filter
      iconv
      # nixpkgs builds intl against ICU 73. Drop this override once it uses the ICU passed by flake.nix or a later one.
      (intl.overrideAttrs { buildInputs = [ icu ]; })
      mbstring
      openssl
      pdo
      pdo_sqlite
      session
      simplexml
      # The Symfony vault encrypts and decrypts its secrets with it.
      sodium
      tokenizer
      xmlwriter
    ]
  )
