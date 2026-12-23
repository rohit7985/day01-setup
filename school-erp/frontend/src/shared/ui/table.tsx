import { ChevronLeft, ChevronRight, Search } from 'lucide-react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import type { useListState } from '@/shared/api/hooks';
import type { Page } from '@/shared/api/types';
import { useMediaQuery } from '@/shared/lib/browser';
import { cn } from '@/shared/lib/cn';
import { formatNumber } from '@/shared/lib/format';
import { Button } from './button';
import type { Option } from './form';
import { Loaded, Message } from './states';

export interface Column<T> { key: string; header: string; cell: (row: T) => ReactNode; align?: 'right' }

/** A table on wide screens, a list of cards on phones. The first column names the row. */
export function DataTable<T extends { id: number }>({ caption, rows, columns }: { caption: string; rows: T[]; columns: Column<T>[] }) {
  const wide = useMediaQuery('(min-width: 768px)');
  const [first, ...rest] = columns;
  if (!first) return null;
  if (!wide) {
    return (
      <ul aria-label={caption} className="space-y-3">
        {rows.map((row) => (
          <li key={row.id} className="rounded-xl border border-line bg-surface p-4">
            <div className="font-semibold">{first.cell(row)}</div>
            <dl className="mt-2 space-y-1.5">
              {rest.map((column) => (
                <div key={column.key} className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
                  <dt className="text-sm text-muted">{column.header}</dt>
                  <dd className="min-w-0 text-right break-words">{column.cell(row)}</dd>
                </div>
              ))}
            </dl>
          </li>
        ))}
      </ul>
    );
  }
  return (
    <div className="overflow-x-auto rounded-xl border border-line bg-surface" tabIndex={0} role="region" aria-label={caption}>
      <table className="w-full border-collapse text-left">
        <caption className="sr-only">{caption}</caption>
        <thead>
          <tr className="border-b border-line bg-raised">
            {columns.map((column) => <th key={column.key} scope="col" className={cn('px-4 py-2.5 text-sm font-semibold whitespace-nowrap', column.align === 'right' && 'text-right')}>{column.header}</th>)}
          </tr>
        </thead>
        <tbody>
          {rows.map((row) => (
            <tr key={row.id} className="border-b border-line last:border-0">
              <th scope="row" className="px-4 py-3 font-medium">{first.cell(row)}</th>
              {rest.map((column) => <td key={column.key} className={cn('px-4 py-3', column.align === 'right' && 'text-right tabular-nums')}>{column.cell(row)}</td>)}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

type ListState = ReturnType<typeof useListState>;

export function SearchBox({ state, label }: { state: ListState; label: string }) {
  const current = state.get('q');
  const [text, setText] = useState(current);
  const [seen, setSeen] = useState(current);
  const timer = useRef<ReturnType<typeof setTimeout>>(undefined);
  // Follow the address bar when Back or "Clear filters" changes it.
  if (seen !== current) { setSeen(current); setText(current); }
  useEffect(() => () => clearTimeout(timer.current), []);
  return (
    <label className="relative block w-full sm:w-72">
      <span className="mb-1 block text-sm font-medium">{label}</span>
      <Search className="pointer-events-none absolute bottom-3 left-3 size-5 text-muted" aria-hidden />
      <input type="search" value={text} maxLength={100} className="h-11 w-full rounded-lg border border-control bg-surface pr-3 pl-10"
        onChange={(event) => {
          const value = event.target.value;
          setText(value);
          clearTimeout(timer.current);
          timer.current = setTimeout(() => { setSeen(value.trim()); state.set({ q: value.trim() }); }, 350);
        }} />
    </label>
  );
}

export function FilterSelect({ state, name, label, all, options }: { state: ListState; name: string; label: string; all?: string; options: readonly Option[] }) {
  return (
    <label className="block w-full sm:w-52">
      <span className="mb-1 block text-sm font-medium">{label}</span>
      <select value={state.get(name)} onChange={(event) => state.set({ [name]: event.target.value })} className="h-11 w-full rounded-lg border border-control bg-surface px-3">
        {all !== undefined && <option value="">{all}</option>}
        {options.map(([value, text]) => <option key={value} value={value}>{text}</option>)}
      </select>
    </label>
  );
}

export function FilterDate({ state, name, label }: { state: ListState; name: string; label: string }) {
  return (
    <label className="block w-full sm:w-44">
      <span className="mb-1 block text-sm font-medium">{label}</span>
      <input type="date" value={state.get(name)} onChange={(event) => state.set({ [name]: event.target.value })} className="h-11 w-full rounded-lg border border-control bg-surface px-3" />
    </label>
  );
}

/** Filters, the list itself, and its pages: every list screen is this. */
export function ListView<T extends { id: number }>({ caption, query, state, columns, filters, empty }: {
  caption: string; state: ListState; columns: Column<T>[]; filters?: ReactNode; empty: { title: string; text: string; action?: ReactNode };
  query: { data: Page<T> | undefined; error: Error | null; refetch: () => unknown; isPlaceholderData: boolean };
}) {
  const { t } = useTranslation();
  const names = [...new Set(['q', ...Object.keys(state.params).map((key) => /^filter\[(.+)]$/.exec(key)?.[1]).filter((name) => name !== undefined)])];
  return (
    <div className="space-y-4">
      {filters && <div className="flex flex-wrap items-end gap-3">{filters}</div>}
      <Loaded query={query}>
        {({ data, meta }) => data.length === 0 ? (
          state.filtered
            ? <Message title={t('list.noMatch')} action={<Button variant="secondary" onClick={() => state.set(Object.fromEntries(names.map((name) => [name, ''])))}>{t('list.clearFilters')}</Button>}>{t('list.noMatchHint')}</Message>
            : <Message title={empty.title} action={empty.action}>{empty.text}</Message>
        ) : (
          <div className={cn('space-y-4 transition-opacity', query.isPlaceholderData && 'opacity-60')} aria-busy={query.isPlaceholderData}>
            <DataTable caption={caption} rows={data} columns={columns} />
            <nav aria-label={t('list.pages')} className="flex flex-wrap items-center justify-between gap-3">
              <p className="text-sm text-muted" aria-live="polite">
                {t('list.showing', { from: formatNumber((meta.current_page - 1) * meta.per_page + 1), to: formatNumber((meta.current_page - 1) * meta.per_page + data.length), total: formatNumber(meta.total) })}
              </p>
              {meta.last_page > 1 && (
                <div className="flex gap-2">
                  <Button variant="secondary" size="sm" disabled={meta.current_page <= 1} onClick={() => state.set({ page: String(meta.current_page - 1) })}><ChevronLeft aria-hidden />{t('list.previous')}</Button>
                  <Button variant="secondary" size="sm" disabled={meta.current_page >= meta.last_page} onClick={() => state.set({ page: String(meta.current_page + 1) })}>{t('list.next')}<ChevronRight aria-hidden /></Button>
                </div>
              )}
            </nav>
          </div>
        )}
      </Loaded>
    </div>
  );
}
