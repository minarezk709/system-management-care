import { describe, expect, it } from 'vitest';
import { fireEvent, render, screen } from '@testing-library/react';
import '../shared/i18n';
import { applyDocumentDirection } from '../shared/i18n';
import { Bdi } from '../shared/components/Bdi';
import { App } from '../App';

describe('Enterprise HIS Frontend Foundation (S1-003, S1-011, S1-012)', () => {
  it('renders Bdi with explicit dir="ltr" isolation for clinical codes', () => {
    render(<Bdi>SHF-2026-0001</Bdi>);
    const el = screen.getByText('SHF-2026-0001');
    expect(el.tagName.toLowerCase()).toBe('bdi');
    expect(el.getAttribute('dir')).toBe('ltr');
  });

  it('defaults to Arabic RTL and toggles cleanly to English LTR', () => {
    applyDocumentDirection('ar');
    expect(document.documentElement.dir).toBe('rtl');
    expect(document.documentElement.lang).toBe('ar');

    render(<App />);
    const toggleBtn = screen.getByRole('button', { name: /English/i });
    fireEvent.click(toggleBtn);

    expect(document.documentElement.dir).toBe('ltr');
    expect(document.documentElement.lang).toBe('en');
  });
});
