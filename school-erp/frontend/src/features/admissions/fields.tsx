import { useTranslation } from 'react-i18next';
import type { AcademicSession } from '@/features/academics/types';
import { useData } from '@/shared/api/hooks';
import { SelectField, type Option } from '@/shared/ui/form';

export function useLevels(): Option[] {
  const { t } = useTranslation();
  return Array.from({ length: 12 }, (_, index) => [index + 1, t('classes.level', { level: index + 1 })]);
}
export const useYears = () => useData<AcademicSession[]>('/academic-sessions');

export function YearAndClass({ years }: { years: AcademicSession[] }) {
  const { t } = useTranslation();
  return (
    <>
      <SelectField name="academic_session_id" label={t('years.year')} placeholder={t('common.choose')} options={years.filter(({ status }) => status !== 'closed').map(({ id, name }) => [id, name])} />
      <SelectField name="class_level" label={t('classes.class')} placeholder={t('common.choose')} options={useLevels()} />
    </>
  );
}
