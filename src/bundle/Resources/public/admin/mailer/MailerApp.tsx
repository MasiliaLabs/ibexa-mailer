import React, { useMemo } from 'react';

import { AdminProviders } from '@masilia-admin-kit/AdminProviders';
import { Alert } from '@masilia-admin-kit/Alert';
import { Notice } from '@masilia-admin-kit/Notice';
import { Spinner } from '@masilia-admin-kit/Spinner';
import { Muted } from '@masilia-admin-kit/Layout';
import { apiBase, createApi } from './api';
import { t } from './messages';
import { ScopesTable } from './ScopesTable';
import { useMailer } from './useMailer';

interface MailerAppProps {
    /** The address of the `data` route of the API, as the page's siteaccess builds it */
    dataUrl: string;
}

/** The mailer page: the default transport and each site, with the transport they use and the way to set it. */
export function MailerApp({ dataUrl }: MailerAppProps): React.ReactElement {
    const api = useMemo(() => createApi((input, init) => window.fetch(input, init), t('ui.failed'), apiBase(dataUrl)), [dataUrl]);
    const { data, loading, failed, reload } = useMailer(api);

    let body: React.ReactElement;
    if (loading) {
        body = <p role="status"><Muted><Spinner label={t('ui.loading')} /> {t('ui.loading')}</Muted></p>;
    } else if (failed || data === null) {
        body = <Alert type="error" title={t('ui.load_failed')} />;
    } else {
        body = (
            <>
                <ScopesTable api={api} data={data} onChange={reload} />
                {data.assistant && data.canManage ? <Notice icon="about-info">{t('ui.assistant')}</Notice> : null}
            </>
        );
    }

    return (
        <AdminProviders t={t} className="masilia-mailer-react">
            <Notice>{t('ui.intro')}</Notice>
            {body}
        </AdminProviders>
    );
}
