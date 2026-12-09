{
  lib,
  stdenvNoCC,
  cacert,
  php,
  tailwindcss_4,
  version,
}:

# The application built for production: vendors without the development ones, compiled assets and a
# warmed cache. It lives in the Nix store, read-only: what it writes goes to cacheDir and dataDir.
let
  root = ../../app;

  # The cache of a release, lost with its container. The compiled container holds this path, so the
  # image must set APP_CACHE_DIR to the same value.
  cacheDir = "/tmp/cache";
  # What must outlive a release. The directories of var/ in stateDirs are links to it, and the image
  # puts the database there.
  dataDir = "/data";
  stateDirs = [
    "sessions"
    "share"
  ];

  only =
    paths:
    lib.fileset.toSource {
      inherit root;
      fileset = lib.fileset.unions (map (path: root + path) paths);
    };

  src = only [
    "/assets"
    "/bin/console"
    "/config"
    "/public"
    "/src"
    "/templates"
    "/translations"
    "/.env"
    "/composer.json"
    "/composer.lock"
    "/importmap.php"
  ];

  # Nix finds a fixed-output derivation by its name and hash alone. Without its inputs in the name, a
  # changed one would silently reuse the downloads of the previous one instead of failing on the hash.
  lockId =
    paths:
    builtins.substring 0 12 (
      builtins.hashString "sha256" (lib.concatMapStrings (path: builtins.hashFile "sha256" (root + path)) paths)
    );

  composerVendor = php.mkComposerVendor {
    pname = "rssbase-${lockId [ "/composer.json" "/composer.lock" ]}";
    version = "0";
    src = only [
      "/composer.json"
      "/composer.lock"
    ];
    vendorHash = "sha256-NyNZNmkAGymr4pYph9cprHzfVQwmlKcDTDyGDDDIVwk=";
  };

  # With the plugins of Composer: the one of symfony/runtime writes vendor/autoload_runtime.php,
  # which bin/console and public/index.php load.
  installVendor = ''
    cp -r ${composerVendor}/vendor vendor
    chmod -R u+w vendor
    composer dump-autoload --no-dev --classmap-authoritative --no-interaction
  '';

  # The JavaScript and CSS packages of importmap.php, which importmap:install downloads from jsDelivr.
  importmapVendor = stdenvNoCC.mkDerivation {
    name = "rssbase-importmap-vendor-${lockId [ "/importmap.php" ]}";
    inherit src;

    # cacert: its hook gives the build the certificate authorities, which Nix hides by default.
    nativeBuildInputs = [
      php
      php.packages.composer
      cacert
    ];

    buildPhase = ''
      ${installVendor}
      APP_ENV=prod php bin/console importmap:install
    '';

    installPhase = ''
      cp -r assets/vendor $out
    '';

    dontFixup = true;

    outputHashMode = "recursive";
    outputHash = "sha256-xdTarLs0IX+lvh8eMo4JPNZhBsEGHSTxyb5U6TGBmvY=";
  };
in
stdenvNoCC.mkDerivation {
  name = "rssbase";
  inherit src;

  nativeBuildInputs = [
    php
    php.packages.composer
  ];
  # For the shebang of bin/console, the only script of the release that runs.
  buildInputs = [ php ];

  env.APP_ENV = "prod";

  buildPhase = ''
    runHook preBuild

    ${installVendor}
    # The version that Sentry receives with each event: the bundle reads SENTRY_RELEASE by default.
    echo 'SENTRY_RELEASE=${version}' > .env.prod.local
    composer dump-env prod --no-interaction

    cp -r ${importmapVendor} assets/vendor

    # The bundle looks there for the binary of the version in symfonycasts_tailwind.yaml, and
    # downloads a missing one: with another version, the build stops on that download.
    mkdir -p var/tailwind/v${tailwindcss_4.version}
    ln -s ${lib.getExe tailwindcss_4} var/tailwind/v${tailwindcss_4.version}/tailwindcss-linux-x64
    php bin/console tailwind:build --minify
    php bin/console tailwind:build assets/styles/admin.css --minify

    php bin/console asset-map:compile

    # The CSS and the JavaScript of EasyAdmin, which it serves from public/bundles/ rather than through AssetMapper.
    php bin/console assets:install public

    runHook postBuild
  '';

  installPhase = ''
    runHook preInstall

    cp -r . $out

    # The compiled container holds absolute paths: it is built where the application runs.
    APP_BUILD_DIR=$out/build APP_CACHE_DIR=${cacheDir} php $out/bin/console cache:warmup

    # Of var/, a release owns the manifest of its compiled assets. The rest is what the build wrote.
    find $out/var -mindepth 1 -maxdepth 1 ! -name assets -exec rm -rf {} +
    for dir in ${toString stateDirs}; do
      ln -s ${dataDir}/$dir $out/var/$dir
    done

    patchShebangs --host $out/bin/console

    runHook postInstall
  '';

  # The fixup of stdenv reads each of the 8,000 files of vendor/ in shell loops, a third of the build, to patch
  # the shebangs of a few development scripts of the packages and to find ELF files that a PHP release has none of.
  dontFixup = true;

  passthru = {
    inherit
      cacheDir
      dataDir
      stateDirs
      composerVendor
      importmapVendor
      ;
  };

  meta.description = "RssBase, built for production";
}
