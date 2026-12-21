import { spawnSync } from "node:child_process";
import { createHash, randomBytes } from "node:crypto";
import {
    mkdtempSync,
    readFileSync,
    rmdirSync,
    unlinkSync,
    writeFileSync,
} from "node:fs";
import { tmpdir } from "node:os";
import { join } from "node:path";
import { parseEnv } from "node:util";

export function loadSshConfig(file) {
    const config = { ...parseEnv(readFileSync(file, "utf8")), ...process.env };
    const {
        SSH_HOST: host,
        SSH_USER: user,
        SSH_PASS: password,
        SSH_ROOT: root,
        SSH_HOST_KEY: hostKey,
    } = config;
    const php = config.SSH_PHP || "php8.3";
    if (!host || !user || !password || !root || !hostKey)
        throw new Error("Заполни scripts/.env.ssh.");
    if (
        !/^[\w.-]+$/.test(host) ||
        !/^[\w.-]+$/.test(user) ||
        !/^\/[\w./-]+$/.test(root) ||
        root
            .split("/")
            .some((part) => part === ".." || part === "public_html") ||
        !/^SHA256:[A-Za-z0-9+/=]+$/.test(hostKey) ||
        !/^[\w./-]+$/.test(php)
    ) {
        throw new Error(
            "Проверь SSH_HOST, SSH_USER, SSH_ROOT, SSH_HOST_KEY и SSH_PHP.",
        );
    }
    return { host, user, password, root, hostKey, php };
}

function run(program, args) {
    const result = spawnSync(program, args, {
        stdio: "inherit",
        windowsHide: true,
    });
    if (result.error || result.status !== 0)
        throw new Error(`${program}: операция завершилась ошибкой.`);
}

function withPassword(config, action) {
    const dir = mkdtempSync(join(tmpdir(), "kiberone-ssh-"));
    const passwordFile = join(dir, "password");
    try {
        writeFileSync(passwordFile, config.password, { mode: 0o600 });
        return action([
            "-batch",
            "-hostkey",
            config.hostKey,
            "-l",
            config.user,
            "-pwfile",
            passwordFile,
        ]);
    } finally {
        unlinkSync(passwordFile);
        rmdirSync(dir);
    }
}

const checkSite = (config) =>
    `cd '${config.root}'; test -f public_html/index.html; test -f KiberOneYii2/composer.json`;

export function checkSsh(config) {
    withPassword(config, (args) =>
        run("plink", [
            "-ssh",
            ...args,
            config.host,
            `set -e; ${checkSite(config)}; ${config.php} -v | head -n 1; echo "Каталог KiberOne подтверждён"`,
        ]),
    );
}

export function deployArchive(config, archive) {
    const hash = createHash("sha256")
        .update(readFileSync(archive))
        .digest("hex");
    const temporary = `.update-${randomBytes(6).toString("hex")}.tar.gz`;
    withPassword(config, (args) => {
        run("pscp", [
            "-sftp",
            ...args,
            archive,
            `${config.host}:${config.root}/${temporary}`,
        ]);
        run("plink", [
            "-ssh",
            ...args,
            config.host,
            [
                "set -e",
                checkSite(config),
                `echo '${hash}  ${temporary}' | sha256sum -c -`,
                `(cd KiberOneYii2 && ${config.php} yii maintenance/backup)`,
                `mv -f '${temporary}' update.tar.gz`,
                "tar -xzf update.tar.gz",
                "cd KiberOneYii2",
                `${config.php} yii migrate --interactive=0`,
                `${config.php} yii project/schema-check`,
                `${config.php} yii maintenance/health-check`,
            ].join("; "),
        ]);
    });
    console.log("Обновление сайта завершено.");
}
