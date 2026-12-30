import type { ReactNode } from 'react';

interface BdiProps {
  children: ReactNode;
  className?: string;
}

/**
 * Isolates LTR clinical codes, MRNs, hashes, UUIDs, and emails inside Arabic RTL text.
 */
export function Bdi({ children, className = '' }: BdiProps) {
  return (
    <bdi dir="ltr" className={`tabular-nums inline-block ${className}`.trim()}>
      {children}
    </bdi>
  );
}
