import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { z } from 'zod';
import type { SchoolClass } from '@/features/academics/types';
import { phone, pinCode } from '@/features/school/profileFields';
import { ApiError } from '@/shared/api/client';
import { useData } from '@/shared/api/hooks';
import { Button } from '@/shared/ui/button';
import { CheckGroup, SelectField, TextField, type Option } from '@/shared/ui/form';
import { Notice } from '@/shared/ui/surface';
import { bloodGroups, genders, purposes, relations, type Child, type Student } from './types';

export const optionalText = (max: number) => z.string().trim().max(max).transform((value) => value || null);
export const requiredPhone = z.string().trim().min(1).pipe(phone);
export const optionalEmail = z.union([z.literal(''), z.string().trim().max(255).pipe(z.email())]).transform((value) => value || null);
export const optionalNumber = z.string().trim().regex(/^([1-9]\d{0,2})?$/).transform((value) => (value === '' ? null : Number(value)));
export const chosenId = z.string().min(1).transform(Number);

/** What is asked about any child: one applying, and one already here. */
export const childShape = {
  first_name: z.string().trim().min(1).max(100), middle_name: optionalText(100), last_name: optionalText(100), dob: z.string().min(1), gender: z.string().min(1),
  address_line1: optionalText(255), address_line2: optionalText(255), city: optionalText(100), state: optionalText(100), pin_code: pinCode, previous_school_name: optionalText(255),
};
export const childDefaults = (child?: Child) => ({
  first_name: child?.first_name ?? '', middle_name: child?.middle_name ?? '', last_name: child?.last_name ?? '', dob: child?.dob ?? '', gender: child?.gender ?? '',
  address_line1: child?.address_line1 ?? '', address_line2: child?.address_line2 ?? '', city: child?.city ?? '', state: child?.state ?? '', pin_code: child?.pin_code ?? '', previous_school_name: child?.previous_school_name ?? '',
});
export const registerShape = { blood_group: z.string().transform((value) => value || null), mobile: phone, email: optionalEmail };
export const registerDefaults = (student?: Student) => ({ blood_group: student?.blood_group ?? '', mobile: student?.mobile ?? '', email: student?.email ?? '' });

export function ChildFields() {
  const { t } = useTranslation();
  return (
    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
      <TextField name="first_name" label={t('students.firstName')} />
      <TextField name="middle_name" label={t('students.middleName')} optional />
      <TextField name="last_name" label={t('students.lastName')} optional />
      <TextField name="dob" type="date" label={t('students.dob')} />
      <SelectField name="gender" label={t('students.gender')} placeholder={t('common.choose')} options={genders.map((value) => [value, t(`students.genders.${value}`)])} />
    </div>
  );
}

export function RegisterFields() {
  const { t } = useTranslation();
  return (
    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
      <SelectField name="blood_group" label={t('students.bloodGroup')} placeholder="—" options={bloodGroups.map((value) => [value, value])} optional />
      <TextField name="mobile" type="tel" inputMode="tel" label={t('students.ownMobile')} optional />
      <TextField name="email" type="email" label={t('students.ownEmail')} optional />
    </div>
  );
}

export function AddressFields() {
  const { t } = useTranslation();
  return (
    <div className="grid gap-4 sm:grid-cols-2">
      <TextField name="address_line1" label={t('students.address')} optional />
      <TextField name="address_line2" label={t('students.address2')} optional />
      <TextField name="city" label={t('students.city')} optional />
      <TextField name="state" label={t('students.state')} optional />
      <TextField name="pin_code" inputMode="numeric" maxLength={6} label={t('students.pin')} optional />
      <TextField name="previous_school_name" label={t('students.previousSchool')} optional />
    </div>
  );
}

export function useRelations(): Option[] {
  const { t } = useTranslation();
  return relations.map((value) => [value, t(`students.relations.${value}`)]);
}

/** Sections of one year (the running one unless named), optionally of one class level. */
export function useSections(sessionId?: number, level?: number, enabled = true): Option[] {
  const query = useData<SchoolClass[]>(sessionId === undefined ? '/classes' : `/classes?filter[session]=${sessionId}`, enabled);
  return (query.data ?? []).filter((row) => level === undefined || row.numeric_level === level).flatMap((row) => row.sections.map((section) => [section.id, `${row.name} ${section.name}`] as const));
}

/** The notice comes first and nothing is ticked for the family (PRIVACY_REQUIREMENTS section 3.2). */
export function ConsentFields({ name = 'consents' }: { name?: string }) {
  const { t } = useTranslation();
  return (
    <div className="space-y-4">
      <Notice className="block space-y-2"><p>{t('consent.notice')}</p><p>{t('consent.rights')}</p></Notice>
      <CheckGroup name={name} label={t('consent.question')} hint={t('consent.hint')} className="sm:grid-cols-1" options={purposes.map((purpose) => [purpose, t(`consent.purposes.${purpose}`)])} />
    </div>
  );
}

/** The server asks before adding a child who may already be here; this shows the question and sends the answer. */
export function useDuplicateCheck<V>(send: (values: V, allow: boolean) => Promise<void>) {
  const [asked, setAsked] = useState<{ text: string; values: V } | null>(null);
  const submit = async (values: V, allow = false) => {
    setAsked(null);
    try {
      await send(values, allow);
    } catch (error) {
      if (!(error instanceof ApiError) || error.code !== 'possible-duplicate') throw error;
      setAsked({ text: error.message, values });
    }
  };
  return { submit, asked };
}

export function DuplicateNotice<V>({ check }: { check: ReturnType<typeof useDuplicateCheck<V>> }) {
  const { t } = useTranslation();
  const { asked, submit } = check;
  if (!asked) return null;
  return <Notice role="alert" tone="amber" action={<Button variant="secondary" onClick={() => void submit(asked.values, true)}>{t('students.addAnyway')}</Button>}>{asked.text}</Notice>;
}
