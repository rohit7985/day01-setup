import { useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';
import { z } from 'zod';
import { useCan } from '@/features/auth/session';
import { moduleKeys, type ModuleKey } from '@/features/school/modules';
import { limitText } from '@/features/school/SubscriptionPage';
import { api } from '@/shared/api/client';
import { useData } from '@/shared/api/hooks';
import type { Plan } from '@/shared/api/types';
import { formatMoney } from '@/shared/lib/format';
import { Button } from '@/shared/ui/button';
import { Modal } from '@/shared/ui/dialog';
import { CheckField, CheckGroup, Form, SubmitButton, TextField, useSchemaForm } from '@/shared/ui/form';
import { Page } from '@/shared/ui/page';
import { Loaded } from '@/shared/ui/states';
import { StatusPill } from '@/shared/ui/status';
import { Card, Facts } from '@/shared/ui/surface';

export function PlansPage() {
  const { t } = useTranslation();
  const editable = useCan()('platform.plans.update');
  const query = useData<Plan[]>('/platform/plans');
  const [editing, setEditing] = useState<Plan | null>(null);
  const price = (amount: string | null) => (amount === null ? t('subscription.noPrice') : formatMoney(amount));
  return (
    <Page title={t('nav.plans')} purpose={t('plans.purpose')}>
      <Loaded query={query}>
        {(plans) => (
          <div className="grid items-start gap-6 lg:grid-cols-3">
            {plans.map((plan) => (
              <Card key={plan.id} title={plan.name} actions={<StatusPill status={plan.is_active ? 'active' : 'inactive'} />}>
                <Facts items={[
                  [t('plans.monthly'), price(plan.price_monthly)], [t('plans.annual'), price(plan.price_annual)],
                  [t('limits.students'), limitText(plan.limits.students, t)], [t('limits.staff'), limitText(plan.limits.staff, t)], [t('limits.branches'), limitText(plan.limits.branches, t)],
                  [t('plans.trial'), t('plans.days', { count: plan.trial_days })], [t('plans.grace'), t('plans.days', { count: plan.grace_days })],
                ]} />
                <p className="mt-4 text-sm text-muted">{t('subscription.modules')}</p>
                <p className="mt-1">{plan.modules.map((module) => t(`modules.${module as ModuleKey}`)).join(', ')}</p>
                {editable && <Button variant="secondary" className="mt-5" aria-label={t('common.editNamed', { name: plan.name })} onClick={() => setEditing(plan)}>{t('common.edit')}</Button>}
              </Card>
            ))}
          </div>
        )}
      </Loaded>
      <Modal open={editing !== null} onOpenChange={() => setEditing(null)} title={t('common.editNamed', { name: editing?.name ?? '' })} description={t('plans.editHint')}>{editing && <PlanForm plan={editing} onDone={() => setEditing(null)} />}</Modal>
    </Page>
  );
}

const amount = z.string().trim().regex(/^(\d{1,10}(\.\d{1,2})?)?$/).transform((value) => value || null);
const limit = z.string().trim().regex(/^([1-9]\d{0,6})?$/).transform((value) => (value === '' ? null : Number(value)));
const dayCount = (max: number) => z.coerce.number().int().min(0).max(max);
const schema = z.object({
  name: z.string().trim().min(1).max(100), price_monthly: amount, price_annual: amount, limits: z.object({ students: limit, staff: limit, branches: limit }),
  trial_days: dayCount(365), grace_days: dayCount(180), is_active: z.boolean(), modules: z.array(z.string()),
});

function PlanForm({ plan, onDone }: { plan: Plan; onDone: () => void }) {
  const { t } = useTranslation();
  const client = useQueryClient();
  const text = (value: number | null) => (value === null ? '' : String(value));
  const form = useSchemaForm(schema, {
    name: plan.name, price_monthly: plan.price_monthly ?? '', price_annual: plan.price_annual ?? '', trial_days: plan.trial_days, grace_days: plan.grace_days, is_active: plan.is_active, modules: plan.modules,
    limits: { students: text(plan.limits.students), staff: text(plan.limits.staff), branches: text(plan.limits.branches) },
  });
  return (
    <Form form={form} onSubmit={async (values) => {
      await api.put(`/platform/plans/${plan.id}`, values);
      await Promise.all(['/platform/plans', '/platform/subscriptions'].map((path) => client.invalidateQueries({ queryKey: [path] })));
      toast.success(t('plans.saved', { name: values.name }));
      onDone();
    }}>
      <TextField name="name" label={t('fields.name')} />
      <div className="grid gap-4 sm:grid-cols-2">
        <TextField name="price_monthly" label={t('plans.monthly')} hint={t('schools.priceHint')} inputMode="decimal" optional />
        <TextField name="price_annual" label={t('plans.annual')} inputMode="decimal" optional />
        <TextField name="trial_days" label={t('plans.trialDays')} inputMode="numeric" />
        <TextField name="grace_days" label={t('plans.graceDays')} inputMode="numeric" />
        <TextField name="limits.students" label={t('limits.students')} hint={t('plans.limitHint')} inputMode="numeric" optional />
        <TextField name="limits.staff" label={t('limits.staff')} inputMode="numeric" optional />
        <TextField name="limits.branches" label={t('limits.branches')} inputMode="numeric" optional />
      </div>
      <CheckGroup name="modules" label={t('subscription.modules')} options={moduleKeys.map((module) => [module, t(`modules.${module}`)])} />
      <CheckField name="is_active" label={t('plans.offered')} />
      <SubmitButton>{t('plans.save')}</SubmitButton>
    </Form>
  );
}
