{
  buildGoModule,
  fetchFromGitHub,
  versionCheckHook,
}:

# The auditor of `castor qa:igor`, built from source: nixpkgs does not package it, and the launcher of its Composer package
# downloads the binary from GitHub at its first run, with no hash to check.
buildGoModule (finalAttrs: {
  pname = "igor";
  version = "0.12.0";

  src = fetchFromGitHub {
    owner = "igor-php";
    repo = "igor-php";
    tag = "v${finalAttrs.version}";
    hash = "sha256-orFZ2BdsEUl7HvPu+cPZTZPv/K4oxwq2iKKvSvG8Ftw=";
  };

  # The tree-sitter parsers are C files, which `go mod vendor` would drop: https://github.com/golang/go/issues/26366
  proxyVendor = true;
  vendorHash = "sha256-K9JqxbkZIv6M4iu4Mlkv3QZcntas1DOMIOQKB9t1T9U=";

  subPackages = [ "cmd/igor" ];

  ldflags = [
    "-s"
    "-w"
    "-X main.Version=${finalAttrs.version}"
  ];

  doInstallCheck = true;
  nativeInstallCheckInputs = [ versionCheckHook ];
  versionCheckProgramArg = "--version";

  meta = {
    description = "Finds the state that leaks between the requests of a FrankenPHP worker";
    homepage = "https://igor-php.dev";
    mainProgram = "igor";
    platforms = [ "x86_64-linux" ];
  };
})
