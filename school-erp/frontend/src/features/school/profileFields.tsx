import type { TFunction } from 'i18next';
import { useTranslation } from 'react-i18next';
import { z } from 'zod';
import type { School } from '@/shared/api/types';
import i18n from '@/shared/i18n';
import { SelectField, TextField } from '@/shared/ui/form';

const text = (max: number) => z.string().trim().max(max).transform((value) => (value === '' ? null : value));
const pattern = (regex: RegExp, message: () => string) => z.string().trim().refine((value) => value === '' || regex.test(value), { error: message }).transform((value) => (value === '' ? null : value));

export const phone = pattern(/^(\+91|0)?[1-9]\d{9}$/, () => i18n.t('validation.phone'));
export const pinCode = pattern(/^[1-9]\d{5}$/, () => i18n.t('validation.pin'));
export const udise = pattern(/^\d{11}$/, () => i18n.t('validation.udise'));
export const optionalText = text;
const optionalEmail = z.union([z.literal(''), z.email().max(190)], { error: () => i18n.t('validation.email') }).transform((value) => (value === '' ? null : value));
const optionalUrl = z.union([z.literal(''), z.url({ protocol: /^https?$/ }).max(255)], { error: () => i18n.t('validation.url') }).transform((value) => (value === '' ? null : value));

export const profileShape = {
  name: z.string().trim().min(1).max(255), name_hi: text(255),
  board: z.string().transform((value) => (value === '' ? null : value)),
  udise_code: udise, affiliation_no: text(64), registration_no: text(64),
  address_line1: text(255), address_line2: text(255), city: text(100), district: text(100), state: text(100), pin_code: pinCode,
  contact_email: optionalEmail, contact_phone: phone, website: optionalUrl,
  principal_name: text(125), principal_phone: phone,
  established_on: z.string().transform((value) => (value === '' ? null : value)),
};
type Key = keyof typeof profileShape;

export function profileDefaults(school?: School): Record<Key, string> {
  return Object.fromEntries((Object.keys(profileShape) as Key[]).map((key) => [key, school?.[key] ?? ''])) as Record<Key, string>;
}

export const boards = ['cbse', 'icse', 'up_board', 'state_other'] as const;

function Group({ title, children }: { title: string; children: React.ReactNode }) {
  return <fieldset><legend className="mb-3 text-lg font-semibold">{title}</legend><div className="grid gap-4 sm:grid-cols-2">{children}</div></fieldset>;
}

export function ProfileFields() {
  const { t } = useTranslation();
  return (
    <div className="space-y-8">
      <Group title={t('profile.identity')}>
        <TextField name="name" label={t('profile.name')} />
        <TextField name="name_hi" label={t('profile.nameHi')} lang="hi" optional />
        <SelectField name="board" label={t('profile.board')} placeholder={t('common.choose')} options={boards.map((board) => [board, t(`boards.${board}`)])} />
        <TextField name="udise_code" label={t('profile.udise')} hint={t('profile.udiseHint')} inputMode="numeric" optional />
        <TextField name="affiliation_no" label={t('profile.affiliation')} optional />
        <TextField name="registration_no" label={t('profile.registration')} optional />
        <TextField name="established_on" type="date" label={t('profile.established')} optional />
      </Group>
      <Group title={t('profile.address')}>
        <TextField name="address_line1" label={t('profile.line1')} autoComplete="address-line1" />
        <TextField name="address_line2" label={t('profile.line2')} autoComplete="address-line2" optional />
        <TextField name="city" label={t('profile.city')} />
        <TextField name="district" label={t('profile.district')} optional />
        <TextField name="state" label={t('profile.state')} />
        <TextField name="pin_code" label={t('profile.pin')} inputMode="numeric" maxLength={6} />
      </Group>
      <Group title={t('profile.contact')}>
        <TextField name="contact_phone" type="tel" label={t('profile.phone')} />
        <TextField name="contact_email" type="email" label={t('profile.email')} optional />
        <TextField name="website" type="url" label={t('profile.website')} optional />
        <span className="hidden sm:block" />
        <TextField name="principal_name" label={t('profile.principal')} optional />
        <TextField name="principal_phone" type="tel" label={t('profile.principalPhone')} optional />
      </Group>
    </div>
  );
}

export function profileFacts(school: School, t: TFunction): [string, React.ReactNode][] {
  const address = [school.address_line1, school.address_line2, school.city, school.district, school.state, school.pin_code].filter(Boolean).join(', ');
  return [
    [t('profile.name'), school.name], [t('profile.nameHi'), school.name_hi], [t('profile.board'), school.board && t(`boards.${school.board as (typeof boards)[number]}`)],
    [t('profile.udise'), school.udise_code], [t('profile.address'), address || null], [t('profile.phone'), school.contact_phone],
    [t('profile.email'), school.contact_email], [t('profile.principal'), school.principal_name],
  ];
}
