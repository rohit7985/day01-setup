import { createHmac } from 'node:crypto';
import { existsSync, readFileSync } from 'node:fs';
import { expect, type Page } from '@playwright/test';

const mailLog = '../backend/storage/logs/mail-e2e.log';
export const demoPassword = 'Chalk-Board-2026';

export async function signIn(page: Page, email: string, password = demoPassword): Promise<void> {
  await page.goto('/login');
  await page.getByLabel('Email').fill(email);
  await page.getByLabel('Password', { exact: true }).fill(password);
  await page.getByRole('button', { name: 'Sign in', exact: true }).click();
  await expect(page).not.toHaveURL(/\/login/);
}

/** The code an authenticator app would show now (RFC 6238). */
export function totp(secret: string, at = Date.now()): string {
  const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
  const bits = [...secret].map((letter) => alphabet.indexOf(letter).toString(2).padStart(5, '0')).join('');
  const key = Buffer.from((bits.match(/.{8}/g) ?? []).map((byte) => parseInt(byte, 2)));
  const counter = Buffer.alloc(8);
  counter.writeBigUInt64BE(BigInt(Math.floor(at / 30_000)));
  const hash = createHmac('sha1', key).update(counter).digest();
  const offset = hash.at(-1)! & 15;
  return String((hash.readUInt32BE(offset) & 0x7fffffff) % 1_000_000).padStart(6, '0');
}

/** The newest link emailed to someone, taken from the development mail log. */
export async function emailedLink(email: string, path: string): Promise<string> {
  let link: string | undefined;
  await expect.poll(() => {
    if (!existsSync(mailLog)) return undefined;
    const log = readFileSync(mailLog, 'utf8').replaceAll('=\n', '').replaceAll('=\r\n', '').replaceAll('=3D', '=').replaceAll('&amp;', '&');
    const message = log.split(/^\[\d{4}-\d\d-\d\d.*?\] /m).reverse().find((text) => text.split('\n').some((line) => line.startsWith('To: ') && line.includes(email)));
    link = message?.match(new RegExp(`${path}#[^\\s"<)\\]]+`))?.[0];
    return link;
  }).toBeTruthy();
  return link!;
}
