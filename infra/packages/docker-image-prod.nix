{
  lib,
  dockerTools,
  writeShellScript,
  writeTextDir,
  bash,
  coreutils,
  cacert,
  php,
  frankenphp,
  ember,
  app,
  tag,
}:

# The application and its runtime, for production: HTTP on port 8080, behind a reverse proxy that
# terminates TLS. It needs SYMFONY_DECRYPTION_SECRET, the key of the vault of app/config/secrets/prod
# that holds its secrets, and a volume on /data to keep the database and the sessions.
let
  user = "1000:1000";

  # The settings of the Symfony performance guide. The code never changes in the image.
  phpIni = writeTextDir "app.ini" ''
    expose_php = 0
    date.timezone = UTC
    session.use_strict_mode = 1
    realpath_cache_size = 4096K
    realpath_cache_ttl = 600
    opcache.interned_strings_buffer = 32
    opcache.max_accelerated_files = 32531
    opcache.memory_consumption = 256
    opcache.validate_timestamps = 0
  '';

  entrypoint = writeShellScript "rssbase-entrypoint" ''
    set -eu

    # Without the key of the vault, the application still starts: it signs the OAuth state with an empty
    # APP_SECRET, and becomes a loopback client, whose callback on 127.0.0.1 cannot work in production.
    # secrets:reveal prints the secret on stderr: only its error is shown.
    if ! error=$(php bin/console secrets:reveal APP_SECRET 2>&1 >/dev/null); then
      echo "$error" >&2
      echo "SYMFONY_DECRYPTION_SECRET must be the key of the vault of config/secrets/prod." >&2
      exit 1
    fi

    # The application reaches them through links, which it cannot create a directory behind.
    mkdir -p ${lib.concatMapStringsSep " " (dir: "${app.dataDir}/${dir}") app.stateDirs}

    php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration --all-or-nothing
    php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration --all-or-nothing \
      --em=workers --configuration=config/migrations/workers.yaml

    # Caddy reads the keys of the Mercure hub in the environment, not in the vault. secrets:reveal prints the
    # secret on stderr.
    MERCURE_PUBLISHER_JWT_KEY=$(php bin/console secrets:reveal MERCURE_JWT_SECRET 2>&1 >/dev/null)
    export MERCURE_PUBLISHER_JWT_KEY
    export MERCURE_SUBSCRIBER_JWT_KEY="$MERCURE_PUBLISHER_JWT_KEY"

    # The worker of Messenger, which reads the feeds: at once for a reader who waits, then each hour on the beat of the
    # schedule. It takes a message of a transport only when the ones before it are empty: a reading that a reader waits
    # for passes before the hourly ones. It stops after an hour,
    # as a long-running PHP process should, and after an error: the loop starts it again.
    (
      while :; do
        php bin/console messenger:consume async feeds_now scheduler_default feeds imports pages --time-limit=3600 --no-interaction || sleep 5
      done
    ) &

    # The worker of the language model: a call takes seconds, and must not delay a reading. The categories that a reader
    # waits for pass before the analyses of the articles. Without the key of the model, nothing reaches its transports.
    (
      while :; do
        php bin/console messenger:consume suggestions analyses --time-limit=3600 --no-interaction || sleep 5
      done
    ) &

    exec "$@"
  '';
in
dockerTools.streamLayeredImage {
  name = "rssbase";
  inherit tag;

  # A new volume mounted on /data takes the owner of this directory. /bin/sh opens a shell in the
  # running container, to reach bin/console.
  fakeRootCommands = ''
    mkdir -m 1777 tmp
    mkdir data bin
    chown ${user} data
    ln -s ${lib.getExe bash} bin/sh
  '';

  config = {
    User = user;
    Entrypoint = [ entrypoint ];
    Cmd = [
      "frankenphp"
      "run"
      "--config"
      "${../frankenphp/Caddyfile}"
      "--adapter"
      "caddyfile"
    ];
    WorkingDir = "${app}";
    Env = [
      "PATH=${
        lib.makeBinPath [
          php
          frankenphp
          ember
          coreutils
        ]
      }:/bin"
      "SSL_CERT_FILE=${cacert}/etc/ssl/certs/ca-bundle.crt"
      "HOME=/tmp"
      "XDG_CONFIG_HOME=/tmp/xdg"
      "XDG_DATA_HOME=/tmp/xdg"
      "PHP_INI_SCAN_DIR=${frankenphp}/lib:${phpIni}"
      "APP_BUILD_DIR=${app}/build"
      "APP_CACHE_DIR=${app.cacheDir}"
      "DATABASE_URL=sqlite:///${app.dataDir}/data.db"
      # The queue of Messenger and the history of its workers, apart from the tables of the application.
      "WORKERS_DATABASE_URL=sqlite:///${app.dataDir}/data_workers.db"
      # The contents of the articles, one SQLite file per feed.
      "ARTICLES_DIR=${app.dataDir}/articles"
      # The English site, for a URL generated outside of a request (src/Kernel.php).
      "DEFAULT_URI=https://rssbase.io"
      # Any host, in plain HTTP: the reverse proxy in front holds the names and the certificates.
      "SERVER_NAME=http://:8080"
      "SERVER_BIND=0.0.0.0"
      # The reverse proxy reaches the container through a private network: its X-Forwarded-* headers
      # tell the application the address of the visitor and that the request came in HTTPS.
      "SYMFONY_TRUSTED_PROXIES=private_ranges"
      # The hub of config/packages/mercure.yaml, served by the FrankenPHP of the container.
      "CADDY_SITE_CONFIG=import mercure_hub"
      # The metrics of HTTP and of the FrankenPHP workers, on the admin endpoint, for Ember:
      # docker exec -it <container> ember
      "CADDY_GLOBAL_OPTIONS=metrics"
      # And on port 9180, for the Prometheus of infra/observability, which reaches it on the network of Dokploy.
      "CADDY_EXTRA_CONFIG=import metrics_server"
      "MERCURE_URL=http://127.0.0.1:8080/.well-known/mercure"
    ];
    ExposedPorts."8080/tcp" = { };
    Volumes.${app.dataDir} = { };
    # Durations in nanoseconds. The admin endpoint of Caddy answers once the server is up.
    Healthcheck = {
      Test = [
        "CMD"
        "php"
        "-r"
        "exit(false === @file_get_contents('http://localhost:2019/metrics') ? 1 : 0);"
      ];
      Interval = 30000000000;
      Timeout = 5000000000;
      StartPeriod = 60000000000;
      Retries = 3;
    };
  };
}
