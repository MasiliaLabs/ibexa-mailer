import { useCallback, useEffect, useState } from 'react';

import type { Api } from './api';
import type { MailerData } from './types';

export interface MailerState {
    data: MailerData | null;
    loading: boolean;
    failed: boolean;
    reload: () => Promise<void>;
}

/**
 * The scopes with their transport and the way the mail really goes, and the providers, loaded once. A write loads them again: saving the
 * default transport changes what every site that has none of its own sends through.
 */
export function useMailer(api: Api): MailerState {
    const [data, setData] = useState<MailerData | null>(null);
    const [loading, setLoading] = useState(true);
    const [failed, setFailed] = useState(false);

    const reload = useCallback(async (): Promise<void> => {
        const result = await api.data();
        if (result.ok) {
            setData(result.data);
            setFailed(false);
        } else {
            setFailed(true);
        }
        setLoading(false);
    }, [api]);

    useEffect(() => {
        void reload();
    }, [reload]);

    return { data, loading, failed, reload };
}
