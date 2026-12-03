import { useEffect, useRef } from 'react';
import { useSearchParams } from 'react-router-dom';

/** Automatically opens a page's primary creation dialog when navigated via ?create=1 and strips the query flag. */
export function useQuickCreateTrigger(onOpen: () => void): void {
  const [searchParams, setSearchParams] = useSearchParams();
  const onOpenRef = useRef(onOpen);
  onOpenRef.current = onOpen;

  useEffect(() => {
    if (searchParams.get('create') === '1') {
      onOpenRef.current();
      const next = new URLSearchParams(searchParams);
      next.delete('create');
      setSearchParams(next, { replace: true });
    }
  }, [searchParams, setSearchParams]);
}
