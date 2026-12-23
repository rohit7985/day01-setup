import '@testing-library/jest-dom/vitest';
import { cleanup, configure } from '@testing-library/react';
import { afterEach, vi } from 'vitest';
import '@/shared/i18n';

afterEach(cleanup);

vi.stubGlobal('matchMedia', (query: string) => ({
  matches: false, media: query, addEventListener: () => {}, removeEventListener: () => {},
}));
vi.stubGlobal('ResizeObserver', class { observe() {} unobserve() {} disconnect() {} });

// Pages load their code on demand, which takes longer than the default second on a busy machine.
configure({ asyncUtilTimeout: 5000 });
