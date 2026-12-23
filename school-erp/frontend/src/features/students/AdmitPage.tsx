import { Plus } from 'lucide-react';
import { useFieldArray } from 'react-hook-form';
import { useTranslation } from 'react-i18next';
import { useNavigate } from 'react-router-dom';
import { z } from 'zod';
import { useSave } from '@/features/academics/useSave';
import { api } from '@/shared/api/client';
import { Button } from '@/shared/ui/button';
import { Form, SelectField, SubmitButton, TextField, useSchemaForm } from '@/shared/ui/form';
import { Page } from '@/shared/ui/page';
import { Card, Notice } from '@/shared/ui/surface';
import { AddressFields, ChildFields, ConsentFields, DuplicateNotice, RegisterFields, childDefaults, childShape, chosenId, optionalEmail, optionalNumber, optionalText, registerDefaults, registerShape, useDuplicateCheck, useRelations, useSections, requiredPhone } from './fields';
import type { Student } from './types';

const schema = z.object({
  ...childShape, ...registerShape, section_id: chosenId, roll_no: optionalNumber, admission_number: optionalText(32), admitted_on: z.string().transform((value) => value || null),
  guardians: z.array(z.object({ name: z.string().trim().min(1).max(255), mobile: requiredPhone, email: optionalEmail, relation: z.string().min(1) })).min(1), consents: z.array(z.string()),
});
const nobody = { name: '', mobile: '', email: '', relation: '' };

export function AdmitPage() {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const sections = useSections();
  const relations = useRelations();
  const form = useSchemaForm(schema, {
    ...childDefaults(), ...registerDefaults(), section_id: '', roll_no: '', admission_number: '', admitted_on: '', guardians: [nobody], consents: [],
  });
  const guardians = useFieldArray({ control: form.control, name: 'guardians' });
  const save = useSave(['/students', '/dashboard', '/guardians', '/reports'], () => undefined);
  const check = useDuplicateCheck(async (values: z.output<typeof schema>, allow) => {
    const { data } = await api.post<{ data: Student }>('/students', { ...values, allow_duplicate: allow });
    await save(t('students.added', { name: data.name, number: data.admission_number }));
    void navigate(`/students/${data.id}`);
  });
  return (
    <Page title={t('students.add')} back={{ to: '/students', label: t('nav.students') }}>
      <Form form={form} onSubmit={(values) => check.submit(values)} className="space-y-6">
        <Card title={t('students.child')}><div className="space-y-4"><ChildFields /><RegisterFields /></div></Card>
        <Card title={t('students.place')}>
          {sections.length === 0 && <Notice tone="amber" className="mb-4">{t('students.noSections')}</Notice>}
          <div className="grid gap-4 sm:grid-cols-2">
            <SelectField name="section_id" label={t('students.section')} placeholder={t('common.choose')} options={sections} />
            <TextField name="roll_no" inputMode="numeric" label={t('students.rollNo')} optional />
            <TextField name="admission_number" label={t('students.admissionNo')} hint={t('students.admissionNoHint')} optional />
            <TextField name="admitted_on" type="date" label={t('students.admittedOn')} hint={t('students.admittedOnHint')} optional />
          </div>
        </Card>
        <Card title={t('students.guardians')} description={t('students.guardiansHint')}>
          <div className="space-y-6">
            {guardians.fields.map((field, index) => (
              <fieldset key={field.id} className="space-y-4">
                <legend className="font-medium">{index === 0 ? t('students.mainGuardian') : t('students.otherGuardian', { number: index + 1 })}</legend>
                <div className="grid gap-4 sm:grid-cols-2">
                  <TextField name={`guardians.${index}.name`} label={t('fields.fullName')} />
                  <SelectField name={`guardians.${index}.relation`} label={t('students.relation')} placeholder={t('common.choose')} options={relations} />
                  <TextField name={`guardians.${index}.mobile`} type="tel" inputMode="tel" label={t('fields.phone')} />
                  <TextField name={`guardians.${index}.email`} type="email" label={t('fields.email')} optional />
                </div>
                {index > 0 && <Button variant="secondary" size="sm" onClick={() => guardians.remove(index)}>{t('classes.remove')}</Button>}
              </fieldset>
            ))}
            {guardians.fields.length < 4 && <Button variant="secondary" onClick={() => guardians.append(nobody)}><Plus aria-hidden />{t('students.addGuardian')}</Button>}
          </div>
        </Card>
        <Card title={t('students.addressTitle')}><AddressFields /></Card>
        <Card title={t('consent.title')}><ConsentFields /></Card>
        <DuplicateNotice check={check} />
        <SubmitButton>{t('students.add')}</SubmitButton>
      </Form>
    </Page>
  );
}
