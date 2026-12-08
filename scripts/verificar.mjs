import { spawnSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { existsSync, mkdtempSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';

const backend = fileURLToPath(new URL('../backend/', import.meta.url));
const frontend = fileURLToPath(new URL('../frontend/', import.meta.url));

function run(label, command, args, cwd, env = process.env) {
  console.log(`\n${label}`);
  const result = spawnSync(command, args, { cwd, env, stdio: 'inherit' });
  if (result.error) console.error(result.error.message);
  return result.status === 0;
}

function testBackend() {
  if (existsSync(join(backend, 'bootstrap/cache/config.php')) || existsSync(join(backend, '.env.testing'))) {
    console.error('Backend: confira a configuração de testes local (.env.testing ou cache de configuração).');
    return false;
  }
  const temp = mkdtempSync(join(tmpdir(), 'petsystem-test-'));
  try {
    return run('Backend · PHPUnit', 'php', ['vendor/bin/phpunit', '--do-not-cache-result'], backend, {
      ...process.env,
      APP_ENV: 'testing',
      APP_KEY: 'base64:' + randomBytes(32).toString('base64'),
      APP_CONFIG_CACHE: join(temp, 'config.php'),
      DB_CONNECTION: 'sqlite',
      DB_DATABASE: ':memory:',
      DB_URL: '',
      SESSION_DRIVER: 'array',
      CACHE_STORE: 'array',
    });
  } finally {
    rmSync(temp, { recursive: true, force: true });
  }
}

const backendPassed = testBackend();
const frontendPassed = process.platform === 'win32'
  ? run('Frontend · testes e build', 'cmd.exe', ['/d', '/c', 'npm.cmd run verify'], frontend)
  : run('Frontend · testes e build', 'npm', ['run', 'verify'], frontend);
if (!backendPassed || !frontendPassed) process.exitCode = 1;
