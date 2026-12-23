import { afterEach, expect, it } from 'vitest';
import i18n from '@/shared/i18n';
import { formatDate, formatDateTime, formatMoney } from './format';

afterEach(() => i18n.changeLanguage('en'));

it.each([['0.00', '₹0.00'], ['1234.5', '₹1,234.50'], ['12345678.90', '₹1,23,45,678.90'], ['99999999999999999.99', '₹99,99,99,99,99,99,99,999.99']])(
  'groups %s the Indian way without losing a paisa', (amount, shown) => expect(formatMoney(amount)).toBe(shown));

it('shows moments in Indian time, whatever the device says', () => {
  expect(formatDate('2026-12-22T19:00:00Z')).toBe('23 Dec 2026');
  expect(formatDateTime('2026-12-22T19:00:00Z')).toMatch(/23 Dec 2026.*12:30/);
  expect(formatDate(null)).toBe('—');
});
