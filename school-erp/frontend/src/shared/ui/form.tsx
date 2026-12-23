import { zodResolver } from '@hookform/resolvers/zod';
import { Eye, EyeOff } from 'lucide-react';
import { useEffect, useId, useRef, useState, type ComponentProps, type ReactNode } from 'react';
import { FormProvider, useForm, useFormContext, type DefaultValues, type FieldValues, type Path, type UseFormReturn } from 'react-hook-form';
import { useTranslation } from 'react-i18next';
import type { z } from 'zod';
import { ApiError } from '@/shared/api/client';
import { cn } from '@/shared/lib/cn';
import { Button } from './button';
import { Reference } from './states';
import { Notice } from './surface';

/**
 * A form whose rules come from one schema. Checked when a field is left, then as it is corrected.
 * Use 'onSubmit' where links sit below the fields: an error appearing on blur would move the link from under the pointer and lose the click.
 */
export function useSchemaForm<S extends z.ZodType<FieldValues, FieldValues>>(schema: S, defaults: DefaultValues<z.input<S>>, mode: 'onTouched' | 'onSubmit' = 'onTouched') {
  return useForm<z.input<S>, unknown, z.output<S>>({ resolver: zodResolver(schema), defaultValues: defaults, mode });
}

/** Submits, puts the server's complaints next to their fields, and keeps what was typed. */
export function Form<I extends FieldValues, O>({ form, onSubmit, children, className }: {
  form: UseFormReturn<I, unknown, O>; onSubmit: (values: O) => Promise<unknown>; children: ReactNode; className?: string;
}) {
  const [failure, setFailure] = useState<{ messages: string[]; reference: string | null } | null>(null);
  const summary = useRef<HTMLDivElement>(null);
  useEffect(() => { if (failure) summary.current?.focus(); }, [failure]);

  const submit = form.handleSubmit(async (values) => {
    setFailure(null);
    try {
      await onSubmit(values);
    } catch (error) {
      if (!(error instanceof ApiError)) throw error;
      const elsewhere: string[] = [];
      let placed = 0;
      for (const [field, messages] of Object.entries(error.errors)) {
        // "role_ids.0" belongs to the role_ids control.
        const name = [field.replace(/\.\d+$/, ''), field].find((candidate) => form.getFieldState(candidate as Path<I>) && hasField(form.getValues(), candidate));
        if (name === undefined) { elsewhere.push(...messages); continue; }
        form.setError(name as Path<I>, { type: 'server', message: messages[0] }, { shouldFocus: placed === 0 });
        placed++;
      }
      if (elsewhere.length > 0 || placed === 0) {
        setFailure({ messages: elsewhere.length > 0 ? elsewhere : [error.message], reference: error.status >= 500 ? error.correlationId : null });
      }
    }
  });

  return (
    <FormProvider {...(form as unknown as UseFormReturn)}>
      <form noValidate onSubmit={(event) => { event.stopPropagation(); void submit(event); }} className={cn('space-y-5', className)}>
        {failure && (
          <Notice ref={summary} tabIndex={-1} role="alert" tone="red">
            {failure.messages.map((message) => <p key={message}>{message}</p>)}
            <Reference id={failure.reference} />
          </Notice>
        )}
        {children}
      </form>
    </FormProvider>
  );
}

function hasField(values: unknown, path: string): boolean {
  let current = values;
  for (const part of path.split('.')) {
    if (typeof current !== 'object' || current === null || !(part in current)) return false;
    current = (current as Record<string, unknown>)[part];
  }
  return true;
}

function useField(name: string) {
  const { register, getFieldState, formState } = useFormContext();
  return { input: register(name), error: getFieldState(name, formState).error?.message };
}

const control = 'w-full rounded-lg border border-control bg-surface px-3 text-ink placeholder:text-muted disabled:bg-raised disabled:text-muted aria-invalid:border-danger aria-invalid:border-2';

interface FieldProps { name: string; label: string; hint?: ReactNode; optional?: boolean; className?: string }

function Field({ label, hint, optional, error, id, className, children }: Omit<FieldProps, 'name'> & {
  id: string; error?: string; children: (aria: { id: string; 'aria-invalid'?: true; 'aria-describedby'?: string }) => ReactNode;
}) {
  const { t } = useTranslation();
  const described = [error && `${id}-error`, hint && `${id}-hint`].filter(Boolean).join(' ') || undefined;
  return (
    <div className={cn('min-w-0', className)}>
      <label htmlFor={id} className="mb-1 block font-medium">
        {label}{optional && <span className="font-normal text-muted"> {t('common.optional')}</span>}
      </label>
      {children({ id, 'aria-invalid': error ? true : undefined, 'aria-describedby': described })}
      {error && <p id={`${id}-error`} className="mt-1 text-sm text-red">{error}</p>}
      {hint && <p id={`${id}-hint`} className="mt-1 text-sm text-muted">{hint}</p>}
    </div>
  );
}

export function TextField({ name, label, hint, optional, className, ...props }: FieldProps & Omit<ComponentProps<'input'>, 'name' | 'className'>) {
  const id = useId();
  const { input, error } = useField(name);
  return (
    <Field {...{ label, hint, optional, error, id, className }}>
      {(aria) => <input type="text" {...props} {...input} {...aria} className={cn(control, 'h-11', props.type === 'color' && 'w-20 p-1')} />}
    </Field>
  );
}

export function PasswordField({ name, label, hint, autoComplete }: FieldProps & { autoComplete: 'current-password' | 'new-password' }) {
  const { t } = useTranslation();
  const id = useId();
  const [visible, setVisible] = useState(false);
  const { input, error } = useField(name);
  return (
    <Field {...{ label, hint, error, id }}>
      {(aria) => (
        <div className="relative">
          <input type={visible ? 'text' : 'password'} autoComplete={autoComplete} autoCapitalize="none" spellCheck={false} {...input} {...aria} className={cn(control, 'h-11 pr-12')} />
          <button type="button" onClick={() => setVisible(!visible)} aria-pressed={visible} aria-label={t('common.showPassword')}
            className="absolute inset-y-0 right-0 grid w-11 place-items-center rounded-lg text-muted hover:text-ink">
            {visible ? <EyeOff className="size-5" aria-hidden /> : <Eye className="size-5" aria-hidden />}
          </button>
        </div>
      )}
    </Field>
  );
}

export function TextArea({ name, label, hint, optional, className, rows = 4 }: FieldProps & { rows?: number }) {
  const id = useId();
  const { input, error } = useField(name);
  return <Field {...{ label, hint, optional, error, id, className }}>{(aria) => <textarea rows={rows} {...input} {...aria} className={cn(control, 'py-2')} />}</Field>;
}

export type Option = readonly [value: string | number, label: string];

export function SelectField({ name, label, hint, optional, className, options, placeholder }: FieldProps & { options: readonly Option[]; placeholder?: string }) {
  const id = useId();
  const { input, error } = useField(name);
  return (
    <Field {...{ label, hint, optional, error, id, className }}>
      {(aria) => (
        <select {...input} {...aria} className={cn(control, 'h-11')}>
          {placeholder !== undefined && <option value="">{placeholder}</option>}
          {options.map(([value, text]) => <option key={value} value={value}>{text}</option>)}
        </select>
      )}
    </Field>
  );
}

export function CheckField({ name, label, hint }: FieldProps) {
  const id = useId();
  const { input, error } = useField(name);
  return (
    <div>
      <label className="flex min-h-11 items-center gap-3 md:min-h-9">
        <input type="checkbox" {...input} className="size-5 shrink-0 accent-primary" aria-describedby={hint ? `${id}-hint` : undefined} />
        <span>{label}</span>
      </label>
      {hint && <p id={`${id}-hint`} className="ml-8 text-sm text-muted">{hint}</p>}
      {error && <p className="ml-8 text-sm text-red">{error}</p>}
    </div>
  );
}

/** Several values of one field, as a labelled group of checkboxes. Values are strings, as HTML has them. */
export function CheckGroup({ name, label, hint, options, className }: FieldProps & { options: readonly Option[] }) {
  const id = useId();
  const { input, error } = useField(name);
  return (
    <fieldset aria-describedby={[error && `${id}-error`, hint && `${id}-hint`].filter(Boolean).join(' ') || undefined}>
      <legend className="mb-1 font-medium">{label}</legend>
      {hint && <p id={`${id}-hint`} className="mb-1 text-sm text-muted">{hint}</p>}
      <div className={cn('grid gap-x-6 sm:grid-cols-2', className)}>
        {options.map(([value, text]) => (
          <label key={value} className="flex min-h-11 items-center gap-3 md:min-h-9">
            <input type="checkbox" value={value} {...input} className="size-5 shrink-0 accent-primary" />
            <span>{text}</span>
          </label>
        ))}
      </div>
      {error && <p id={`${id}-error`} className="mt-1 text-sm text-red">{error}</p>}
    </fieldset>
  );
}

export function SubmitButton({ children, className, danger }: { children: ReactNode; className?: string; danger?: boolean }) {
  const { formState } = useFormContext();
  return <Button type="submit" variant={danger ? 'danger' : 'primary'} busy={formState.isSubmitting} className={className}>{children}</Button>;
}
