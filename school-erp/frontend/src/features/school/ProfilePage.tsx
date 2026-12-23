import { useEffect, useRef } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { useLocation } from 'react-router-dom';
import { toast } from 'sonner';
import { z } from 'zod';
import { Crest } from '@/app/AppShell';
import { useCanChange, useSchool } from '@/features/auth/session';
import { api } from '@/shared/api/client';
import { useAction, useData } from '@/shared/api/hooks';
import { refreshSession } from '@/shared/api/queryClient';
import type { School } from '@/shared/api/types';
import { Button } from '@/shared/ui/button';
import { Form, SubmitButton, TextField, useSchemaForm } from '@/shared/ui/form';
import { Page } from '@/shared/ui/page';
import { Loaded } from '@/shared/ui/states';
import { Card, Facts } from '@/shared/ui/surface';
import { ProfileFields, profileDefaults, profileFacts, profileShape } from './profileFields';

export function ProfilePage() {
  const { t } = useTranslation();
  const change = useCanChange();
  const query = useData<School>('/school/profile');
  const { hash } = useLocation();
  const loaded = query.data !== undefined;
  useEffect(() => { if (loaded && hash) document.getElementById(hash.slice(1))?.scrollIntoView(); }, [loaded, hash]);
  return (
    <Page title={t('nav.school')} purpose={t('profile.purpose')}>
      <Loaded query={query} rows={8}>
        {(school) => (
          <>
            <Card>{change('school.update') ? <ProfileForm school={school} /> : <Facts items={profileFacts(school, t)} />}</Card>
            {change('school.branding.update') && <Branding school={school} />}
          </>
        )}
      </Loaded>
    </Page>
  );
}

const schema = z.object(profileShape);

function ProfileForm({ school }: { school: School }) {
  const { t } = useTranslation();
  const client = useQueryClient();
  const form = useSchemaForm(schema, profileDefaults(school));
  return (
    <Form form={form} onSubmit={async (values) => {
      const { data } = await api.put<{ data: School }>('/school/profile', values);
      client.setQueryData(['/school/profile'], data);
      form.reset(profileDefaults(data));
      await Promise.all([client.invalidateQueries({ queryKey: ['/dashboard'] }), refreshSession()]);
      toast.success(t('profile.saved'));
    }}>
      <ProfileFields />
      <SubmitButton>{t('profile.save')}</SubmitButton>
    </Form>
  );
}

const colour = z.string().regex(/^#[0-9a-f]{6}$/i);
const colours = z.object({ primary_color: colour, secondary_color: colour });

function Branding({ school }: { school: School }) {
  const { t } = useTranslation();
  const { writable } = useSchool();
  const client = useQueryClient();
  const file = useRef<HTMLInputElement>(null);
  const form = useSchemaForm(colours, { primary_color: school.primary_color ?? '#0f5b49', secondary_color: school.secondary_color ?? '#f0a92e' });
  const upload = useAction((logo: File) => {
    const body = new FormData();
    body.set('logo', logo);
    return api.post('/school/logo', body);
  }, { success: t('branding.logoSaved'), refresh: ['/school/profile', '/dashboard'], onDone: () => void refreshSession() });
  return (
    <Card id="branding" title={t('branding.title')} description={t('branding.intro')} className="scroll-mt-20">
      <div className="grid gap-8 sm:grid-cols-2">
        <div>
          <p className="mb-2 font-medium">{t('branding.logo')}</p>
          <div className="flex items-center gap-4">
            <Crest size={72} />
            <div>
              <input ref={file} type="file" accept="image/png,image/jpeg,image/webp" className="sr-only" tabIndex={-1} aria-label={t('branding.logo')}
                onChange={(event) => { const chosen = event.target.files?.[0]; if (chosen) upload.mutate(chosen); event.target.value = ''; }} />
              <Button variant="secondary" busy={upload.isPending} disabled={!writable} onClick={() => file.current?.click()}>{t(school.has_logo ? 'branding.replace' : 'branding.upload')}</Button>
              <p className="mt-1 text-sm text-muted">{t('branding.logoHint')}</p>
            </div>
          </div>
        </div>
        <Form form={form} onSubmit={async (values) => {
          await api.put('/school/branding', values);
          await Promise.all([client.invalidateQueries({ queryKey: ['/school/profile'] }), refreshSession()]);
          toast.success(t('branding.coloursSaved'));
        }}>
          <div className="flex flex-wrap gap-6">
            <TextField name="primary_color" type="color" label={t('branding.primary')} />
            <TextField name="secondary_color" type="color" label={t('branding.secondary')} />
          </div>
          <SubmitButton>{t('branding.save')}</SubmitButton>
        </Form>
      </div>
    </Card>
  );
}
