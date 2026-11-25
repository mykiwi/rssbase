{
  stdenvNoCC,
  fetchurl,
  versionCheckHook,
}:

# Upstream's static binary: nixpkgs does not package Ember.
stdenvNoCC.mkDerivation (finalAttrs: {
  pname = "ember";
  version = "1.7.1";

  src = fetchurl {
    url = "https://github.com/alexandre-daubois/ember/releases/download/v${finalAttrs.version}/ember_${finalAttrs.version}_linux_amd64.tar.gz";
    hash = "sha256-93upgYy5WrcJVbS//o02cRdPmGeDw4dVlmMRPnvOUo8=";
  };

  sourceRoot = ".";

  installPhase = ''
    runHook preInstall
    install -Dm755 ember $out/bin/ember
    runHook postInstall
  '';

  doInstallCheck = true;
  nativeInstallCheckInputs = [ versionCheckHook ];

  meta = {
    description = "Real-time monitoring of Caddy and FrankenPHP, through the admin API";
    homepage = "https://github.com/alexandre-daubois/ember";
    mainProgram = "ember";
    platforms = [ "x86_64-linux" ];
  };
})
