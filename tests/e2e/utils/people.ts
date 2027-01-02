import { expect, type APIRequestContext, type Browser } from '@playwright/test';
import { ADMIN, ANONYMOUS, SITE_URL, wp, wpEval } from './wp-env';

/** What people with different rights can reach. Create the users in beforeAll and delete them in afterAll. */

const USERS = { subscriber: 'subscriber', editor: 'editor', owner: 'subscriber' };
const PASSWORD = `e2e-${Math.random().toString(36).slice(2)}`;

export type PersonName = 'admin' | 'visitor' | keyof typeof USERS;
export type Person = { request: APIRequestContext; read: (url: string) => Promise<string>; nonce: (action: string) => string };

/** `owner` may see the entries of their own forms only, and may use WordPress's exports. */
export function createUsers(): void {
  for (const [name, role] of Object.entries(USERS)) {
    wp('user', 'create', `e2e_${name}`, `e2e_${name}@example.com`, `--role=${role}`, `--user_pass=${PASSWORD}`);
  }
  wp('eval', `
    $user = get_user_by( 'login', 'e2e_owner' );
    foreach ( array( 'everest_forms_view_forms', 'everest_forms_view_entries', 'export' ) as $cap ) {
      $user->add_cap( $cap );
    }
  `);
}

export const deleteUsers = (): void =>
  void wp('user', 'delete', ...Object.keys(USERS).map((name) => `e2e_${name}`), '--reassign=1', '--yes');

export const giveToOwner = (formId: number): void =>
  void wp('eval', `wp_update_post( array( 'ID' => ${formId}, 'post_author' => get_user_by( 'login', 'e2e_owner' )->ID ) );`);

/** Logs in through WordPress. `nonce` is valid for that login, so a refusal comes from the permission check and not from a missing nonce. */
export async function as(browser: Browser, name: PersonName): Promise<Person> {
  const { request, cookies } = await loggedIn(browser, name);
  const login = cookies.find((cookie) => cookie.name.startsWith('wordpress_logged_in_'))?.value ?? '';
  expect(!!login, `Wrong login state for ${name}.`).toBe(name !== 'visitor');
  return {
    request,
    read: async (url) => (await request.get(url)).text(),
    nonce: (action) =>
      wpEval(`( function () {
        $_COOKIE[ LOGGED_IN_COOKIE ] = '${decodeURIComponent(login)}';
        wp_set_current_user( (int) wp_validate_auth_cookie( $_COOKIE[ LOGGED_IN_COOKIE ], 'logged_in' ) );
        return wp_create_nonce( '${action}' );
      } )()`),
  };
}

async function loggedIn(browser: Browser, name: PersonName) {
  const context = await browser.newContext({ ...ANONYMOUS, baseURL: SITE_URL });
  if (name !== 'visitor') {
    const form = name === 'admin' ? { log: ADMIN.user, pwd: ADMIN.password } : { log: `e2e_${name}`, pwd: PASSWORD };
    await context.request.post('/wp-login.php', { form });
  }
  return { request: context.request, cookies: await context.cookies() };
}
