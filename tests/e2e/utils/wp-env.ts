import { spawnSync } from 'child_process';
import fs from 'fs';
import path from 'path';

/** The wp-env test site described by `tests/e2e/.wp-env.json`. Pro points E2E_DIR at its own tests/e2e, to run these tests on its site. */

const E2E_DIR = process.env.E2E_DIR ?? path.join(__dirname, '..');
const ARTIFACTS = path.join(E2E_DIR, '..', '..', 'test-results');

export const SITE_URL = `http://localhost:${process.env.WP_ENV_PORT ?? '8892'}`;
export const ADMIN = { user: 'admin', password: 'password' }; // wp-env's fixed login
export const ADMIN_STATE = path.join(E2E_DIR, '.auth', 'wp-env-admin.json');
/** For browser.newContext(): without this, Playwright passes the project's admin login on to the new context. */
export const ANONYMOUS = { storageState: { cookies: [], origins: [] } };
const SEED_FILE = path.join(E2E_DIR, '.auth', 'seed.json');

export type Seed = { formId: number; pageUrl: string; title: string };

export const writeSeed = (seed: Seed): void => {
  fs.mkdirSync(path.dirname(SEED_FILE), { recursive: true });
  fs.writeFileSync(SEED_FILE, JSON.stringify(seed));
};

export const readSeed = (): Seed => JSON.parse(fs.readFileSync(SEED_FILE, 'utf8'));

export function wpEnv(...args: string[]): string {
  const bin = path.join(path.dirname(require.resolve('@wordpress/env/package.json')), 'bin', 'wp-env');
  const run = spawnSync(process.execPath, [bin, ...args], {
    cwd: E2E_DIR,
    encoding: 'utf8',
    maxBuffer: 64 * 1024 * 1024,
  });
  if (run.error) throw run.error;
  if (run.status !== 0) {
    throw new Error(`wp-env ${args.join(' ')} failed (${run.status}):\n${run.stdout}\n${run.stderr}`);
  }
  // wp-env writes its own progress to stderr, so stdout is only the command's answer.
  return run.stdout.trim();
}

export const wp = (...args: string[]): string => wpEnv('run', 'cli', 'wp', ...args);

/** Run PHP on the site and return its result. Markers keep it apart from anything else that prints. */
export function wpEval<T>(expression: string): T {
  const out = wp('eval', `echo '<<E2E'; echo wp_json_encode( ${expression} ); echo 'E2E>>';`);
  const match = /<<E2E([\s\S]*)E2E>>/.exec(out);
  if (!match) throw new Error(`No answer from: ${expression}\n${out}`);
  return JSON.parse(match[1]) as T;
}

const LOG = '/var/www/html/wp-content/debug.log';

export const clearDebugLog = (): void => void wpEnv('run', 'cli', 'sh', '-c', `: > ${LOG}`);

/** WordPress's debug log. Read with `cat`, so it still works when the plugin breaks PHP. */
export const debugLog = (): string => wpEnv('run', 'cli', 'sh', '-c', `cat ${LOG} 2>/dev/null || true`);

export function saveDebugLog(): void {
  fs.mkdirSync(ARTIFACTS, { recursive: true });
  fs.writeFileSync(path.join(ARTIFACTS, 'debug.log'), debugLog());
}
