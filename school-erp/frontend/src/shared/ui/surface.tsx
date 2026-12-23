import type { LucideIcon } from 'lucide-react';
import type { ComponentProps, ReactNode } from 'react';
import { cn } from '@/shared/lib/cn';

export function Card({ title, description, actions, className, children, ...props }: Omit<ComponentProps<'section'>, 'title'> & {
  title?: ReactNode; description?: ReactNode; actions?: ReactNode;
}) {
  return (
    <section className={cn('rounded-xl border border-line bg-surface p-4 sm:p-6', className)} {...props}>
      {(title || actions) && (
        <div className="mb-4 flex flex-wrap items-start justify-between gap-3">
          <div>
            {title && <h2 className="text-lg leading-tight">{title}</h2>}
            {description && <p className="mt-1 max-w-prose text-sm text-muted">{description}</p>}
          </div>
          {actions}
        </div>
      )}
      {children}
    </section>
  );
}

const tones = {
  green: 'bg-green-soft text-green', amber: 'bg-amber-soft text-amber', red: 'bg-red-soft text-red', slate: 'bg-slate-soft text-slate', neutral: 'bg-raised text-ink',
};
export type Tone = keyof typeof tones;

export function Badge({ tone = 'neutral', children }: { tone?: Tone; children: ReactNode }) {
  return <span className={cn('inline-flex items-center rounded-md px-2 py-0.5 text-sm font-medium whitespace-nowrap', tones[tone])}>{children}</span>;
}

export function Notice({ tone = 'neutral', icon: Icon, children, action, className, ...props }: ComponentProps<'div'> & { tone?: Tone; icon?: LucideIcon; action?: ReactNode }) {
  return (
    <div className={cn('flex flex-wrap items-center gap-x-3 gap-y-2 rounded-lg px-4 py-3 text-sm', tones[tone], className)} {...props}>
      {Icon && <Icon className="size-5 shrink-0" aria-hidden />}
      <div className="min-w-0 flex-1 basis-56">{children}</div>
      {action}
    </div>
  );
}

/** Label and value pairs. */
export function Facts({ items }: { items: [ReactNode, ReactNode][] }) {
  return (
    <dl className="grid gap-x-6 gap-y-3 sm:grid-cols-[minmax(9rem,max-content)_1fr]">
      {items.map(([label, value], index) => (
        <div key={index} className="contents">
          <dt className="text-sm text-muted">{label}</dt>
          <dd className="-mt-2 break-words sm:mt-0">{value ?? '—'}</dd>
        </div>
      ))}
    </dl>
  );
}
