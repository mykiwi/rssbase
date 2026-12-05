{
  php,
  fetchFromGitHub,
  pkg-config,
  pcre2,
}:

# The coverage driver of `castor qa:coverage`, built against ./php.nix: pie cannot install into the Nix store, and
# nixpkgs does not package turbocov.
php.buildPecl rec {
  pname = "turbocov";
  version = "0.1.3";

  src = fetchFromGitHub {
    owner = "shipmonk-rnd";
    repo = "turbocov";
    tag = version;
    hash = "sha256-60mMRzhfM0ffsrdqYUGTBUZRbCnELR1tfGCCrYpP0v8=";
  };

  # php_pcre.h includes pcre2.h, which the PHP of Nix takes from its own PCRE2 rather than the bundled one.
  nativeBuildInputs = [ pkg-config ];
  buildInputs = [ pcre2 ];

  doCheck = true;

  meta = {
    description = "Line coverage for PHP at near-native speed";
    homepage = "https://github.com/shipmonk-rnd/turbocov";
    platforms = [ "x86_64-linux" ];
  };
}
