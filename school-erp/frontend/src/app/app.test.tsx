import { QueryClientProvider } from '@tanstack/react-query';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { createMemoryRouter, RouterProvider } from 'react-router-dom';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { safeNext } from '@/features/auth/LoginPage';
import { queryClient } from '@/shared/api/queryClient';
import type { Me } from '@/shared/api/types';
import { routes } from './router';

const school = { id: 1, code: 'SUN', name: 'Sunrise School', status: 'active', has_logo: false, primary_color: null };
const session = (permissions: string[], extra: object = {}): Me => ({
  user: { id: 1, name: 'Asha', email: 'asha@sunrise.test', phone: null, locale: 'en', mfa_enabled: false, last_login_at: null },
  is_platform_admin: false, mfa_setup_required: false, platform_permissions: [], schools: [{ id: 1, name: 'Sunrise School', code: 'SUN', status: 'active' }],
  active_school: { school, usable: true, roles: [], permissions, modules: [], subscription_status: 'active', writable: true, default_locale: 'en', support_expires_at: null, ...extra },
}) as unknown as Me;

let answers: Record<string, { status?: number; body: unknown }>;
const sent: { path: string; body: unknown }[] = [];

beforeEach(() => {
  queryClient.clear();
  sent.length = 0;
  vi.stubGlobal('fetch', async (url: string, init: RequestInit) => {
    const path = `${init.method} ${url.replace('/api/v1', '').split('?')[0]}`;
    sent.push({ path, body: typeof init.body === 'string' ? JSON.parse(init.body) : null });
    const found = answers[path] ?? { status: 404, body: { code: 'not-found', detail: 'Not found' } };
    return new Response(JSON.stringify(found.body), { status: found.status ?? 200 });
  });
});

function open(path: string) {
  const router = createMemoryRouter(routes, { initialEntries: [path] });
  render(<QueryClientProvider client={queryClient}><RouterProvider router={router} /></QueryClientProvider>);
  return router;
}

describe('sign-in guard', () => {
  it('sends a stranger to sign in and remembers where they were going', async () => {
    answers = { 'GET /auth/me': { status: 401, body: { code: 'unauthenticated', detail: '' } } };
    const router = open('/people?q=asha');
    expect(await screen.findByRole('heading', { name: 'Sign in' })).toBeVisible();
    expect(router.state.location.search).toBe(`?next=${encodeURIComponent('/people?q=asha')}`);
  });

  it('asks for a code only when the account needs one', async () => {
    const user = userEvent.setup();
    answers = {
      'GET /auth/me': { status: 401, body: { code: 'unauthenticated', detail: '' } },
      'POST /auth/login': { status: 401, body: { code: 'mfa-required', detail: 'Code needed' } },
    };
    open('/login');
    await user.type(await screen.findByLabelText('Email'), 'admin@platform.test');
    await user.type(screen.getByLabelText('Password'), 'secret words here');
    await user.click(screen.getByRole('button', { name: 'Sign in' }));
    await user.type(await screen.findByLabelText('6-digit code'), '123456');
    await user.click(screen.getByRole('button', { name: 'Sign in' }));
    await waitFor(() => expect(sent.at(-1)?.body).toMatchObject({ email: 'admin@platform.test', mfa_code: '123456' }));
  });

  it('keeps an unenrolled administrator on the two-step screen', async () => {
    answers = {
      'GET /auth/me': { body: { data: { ...session([]), is_platform_admin: true, mfa_setup_required: true, active_school: null } } },
      'POST /auth/mfa/setup': { body: { data: { secret: 'ABCDEFGH', otpauth_uri: 'otpauth://totp/x' } } },
    };
    open('/platform/schools');
    expect(await screen.findByRole('heading', { name: 'Protect your administrator account' })).toBeVisible();
    expect(await screen.findByText('ABCD EFGH')).toBeVisible();
  });

  it.each(['//evil.test', '/\\evil.test', 'https://evil.test', '/\t/evil.test', null])('refuses to continue to %s', (next) => expect(safeNext(next)).toBeNull());
  it('continues inside the app', () => expect(safeNext('/people?q=1')).toBe('/people?q=1'));
});

describe('permissions on screen', () => {
  it('shows only the menu items the person may open', async () => {
    answers = { 'GET /auth/me': { body: { data: session(['member.view']) } }, 'GET /dashboard': { body: { data: {} } } };
    open('/dashboard');
    expect(await screen.findByRole('link', { name: 'People' })).toBeVisible();
    expect(screen.queryByRole('link', { name: 'Roles' })).toBeNull();
    expect(screen.queryByRole('link', { name: 'Schools' })).toBeNull();
  });

  it('explains a page the person may not open, without asking the server for it', async () => {
    answers = { 'GET /auth/me': { body: { data: session([]) } } };
    open('/audit');
    expect(await screen.findByText('You do not have access to this')).toBeVisible();
    expect(sent.map(({ path }) => path)).not.toContain('GET /audit-logs');
  });

  it('hides changes when the subscription has ended', async () => {
    answers = {
      'GET /auth/me': { body: { data: session(['member.view', 'member.manage'], { writable: false, subscription_status: 'expired' }) } },
      'GET /members': { body: { data: [], meta: { current_page: 1, last_page: 1, per_page: 25, total: 0 } } },
    };
    open('/people');
    expect(await screen.findByText(/can be viewed but not changed/)).toBeVisible();
    expect(await screen.findByText('No people yet')).toBeVisible();
    expect(screen.queryByRole('button', { name: 'Invite person' })).toBeNull();
  });
});

it('puts a server complaint beside its field and keeps what was typed', async () => {
  const user = userEvent.setup();
  answers = {
    'GET /auth/me': { body: { data: session(['member.view', 'member.manage']) } },
    'GET /members': { body: { data: [], meta: { current_page: 1, last_page: 1, per_page: 25, total: 0 } } },
    'GET /roles/assignable': { body: { data: [{ id: 5, slug: 'librarian', name: 'Librarian' }] } },
    'POST /invitations': { status: 422, body: { code: 'validation', detail: 'Some fields need attention.', errors: { email: ['Already a member.'], 'role_ids.0': ['Not allowed.'] } } },
  };
  open('/people');
  await user.click(await screen.findByRole('button', { name: 'Invite person' }));
  await user.type(await screen.findByLabelText('Full name'), 'Meera');
  await user.type(screen.getByLabelText('Email'), 'meera@sunrise.test');
  await user.click(await screen.findByLabelText('Librarian'));
  await user.click(screen.getByRole('button', { name: 'Send invitation' }));
  expect(await screen.findByText('Already a member.')).toBeVisible();
  expect(screen.getByText('Not allowed.')).toBeVisible();
  expect(screen.getByLabelText('Email')).toHaveFocus();
  expect(screen.getByLabelText('Email')).toHaveValue('meera@sunrise.test');
  expect(sent.find(({ path }) => path === 'POST /invitations')?.body).toEqual({ name: 'Meera', email: 'meera@sunrise.test', phone: null, role_ids: [5] });
});
