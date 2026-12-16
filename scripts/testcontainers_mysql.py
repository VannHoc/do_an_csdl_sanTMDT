"""Run Laravel integration tests on a disposable MySQL, without the Compose DB."""
import base64
import os
from pathlib import Path
import secrets
import subprocess
import time

from testcontainers.core.container import DockerContainer


ROOT = Path(__file__).resolve().parents[1]


def main():
    os.chdir(ROOT)
    image = subprocess.check_output(
        ["docker", "compose", "images", "-q", "app"], text=True
    ).strip().splitlines()
    if not image:
        raise SystemExit("Start the project first: docker compose up -d app")
    password = secrets.token_hex(24)
    mysql = (
        DockerContainer("mysql:8.4.13")
        .with_env("MYSQL_RANDOM_ROOT_PASSWORD", "yes")
        .with_env("MYSQL_DATABASE", "dt05_test")
        .with_env("MYSQL_USER", "dt05_test")
        .with_env("MYSQL_PASSWORD", password)
        .with_command("--default-time-zone=+07:00 --innodb-ft-min-token-size=2 "
                      "--log-bin-trust-function-creators=1")
    )
    with mysql:
        db = mysql.get_wrapped_container()
        for _ in range(90):
            code, result = db.exec_run(
                ["mysql", "-h127.0.0.1", "-udt05_test", "dt05_test", "-NBe",
                 "SELECT VERSION(), @@time_zone, @@innodb_ft_min_token_size"],
                environment={"MYSQL_PWD": password},
            )
            if code == 0:
                print("MySQL:", result.decode().strip(), flush=True)
                break
            time.sleep(1)
        else:
            raise RuntimeError(result.decode())

        # Share only the test server's network namespace. No published DB port.
        env = dict(APP_ENV="testing", DT05_EPHEMERAL="1", APP_CONFIG_CACHE="/tmp/dt05-config.php",
                   APP_KEY="base64:" + base64.b64encode(os.urandom(32)).decode(),
                   DB_URL="", DB_CONNECTION="mysql", DB_HOST="127.0.0.1",
                   DB_PORT="3306", DB_DATABASE="dt05_test", DB_SOCKET="",
                   DB_USERNAME="dt05_test", DB_PASSWORD=password,
                   SESSION_DRIVER="array", CACHE_STORE="array", TZ="Asia/Ho_Chi_Minh")
        subprocess.run([
            "docker", "run", "--rm", "--network", "container:" + db.id,
            "-v", f"{ROOT}:/var/www/html:ro", "--tmpfs", "/var/www/html/storage",
            "--tmpfs", "/var/www/html/bootstrap/cache",
            *[arg for key in env for arg in ("-e", key)],
            "--entrypoint", "sh", image[0], "-ec",
            "mkdir -p storage/framework/views storage/logs; "
            "php artisan migrate --seed --no-interaction && "
            "php vendor/bin/phpunit --no-progress --do-not-cache-result "
            "--fail-on-skipped --fail-on-empty-test-suite --testdox "
            "tests/Feature/CatalogRevenueTest.php tests/MySQL",
        ], env={**os.environ, **env}, check=True)


if __name__ == "__main__":
    main()
