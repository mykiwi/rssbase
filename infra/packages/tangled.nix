{
  stdenvNoCC,
  fetchurl,
  versionCheckHook,
}:

# Upstream's static binary: nixpkgs does not package the CLI of Tangled, and the `cli` package of its flake builds the
# whole Rust workspace of tangled.org/core, behind fifteen inputs.
stdenvNoCC.mkDerivation (finalAttrs: {
  pname = "tangled";
  version = "0.1.0";

  src = fetchurl {
    url = "https://tangled.org/tangled.org/core/tags/cli-v${finalAttrs.version}/download/tangled-v${finalAttrs.version}-x86_64-linux.tar.gz";
    hash = "sha256-lEWQ8ib2BEf4kYb+scBih+sUYIQ9rOxXU+QVCBoO23M=";
  };

  # The archive holds bin/ and share/ (man pages, completions of bash, zsh and fish), in the layout of a prefix.
  installPhase = ''
    runHook preInstall
    mkdir -p $out
    cp -r bin share $out/
    runHook postInstall
  '';

  doInstallCheck = true;
  nativeInstallCheckInputs = [ versionCheckHook ];

  meta = {
    description = "Command line client of Tangled: the issues, pull requests and pipelines of the repository";
    homepage = "https://cli.tangled.org";
    mainProgram = "tangled";
    platforms = [ "x86_64-linux" ];
  };
})
