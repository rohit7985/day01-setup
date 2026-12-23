import { cva, type VariantProps } from 'class-variance-authority';
import { LoaderCircle } from 'lucide-react';
import { Slot } from 'radix-ui';
import type { ComponentProps } from 'react';
import { cn } from '@/shared/lib/cn';

const styles = cva(
  'inline-flex items-center justify-center gap-2 rounded-lg font-medium transition-colors disabled:opacity-60 disabled:cursor-not-allowed [&_svg]:size-4 [&_svg]:shrink-0',
  {
    variants: {
      variant: {
        primary: 'bg-primary text-on-primary hover:bg-primary-strong',
        secondary: 'border border-control bg-surface text-ink hover:bg-raised',
        ghost: 'text-ink hover:bg-raised',
        danger: 'bg-danger text-on-danger hover:opacity-90',
      },
      size: { default: 'min-h-11 px-4 py-2', sm: 'min-h-11 px-3 py-1 text-sm md:min-h-9', icon: 'size-11 [&_svg]:size-5' },
    },
    defaultVariants: { variant: 'primary', size: 'default' },
  },
);

type Props = ComponentProps<'button'> & VariantProps<typeof styles> & { asChild?: boolean; busy?: boolean };

export function Button({ className, variant, size, asChild, busy, children, disabled, type = 'button', ...props }: Props) {
  if (asChild) return <Slot.Root className={cn(styles({ variant, size }), className)} {...props}>{children}</Slot.Root>;
  return (
    <button type={type} className={cn(styles({ variant, size }), className)} disabled={disabled || busy} aria-busy={busy || undefined} {...props}>
      {busy && <LoaderCircle className="animate-spin" aria-hidden />}
      {children}
    </button>
  );
}
