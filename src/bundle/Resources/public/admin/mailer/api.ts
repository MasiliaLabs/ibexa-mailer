import { request } from '@masilia-admin-kit/http';
import type { ApiResult, Fetcher } from '@masilia-admin-kit/http';
import type { MailerData, ScopeDto, TransportBody } from './types';

/** The base of the API of the page, from the address of its `data` route (the page knows its siteaccess prefix: the script does not guess it). */
export function apiBase(dataUrl: string): string {
    return dataUrl.replace(/\/data$/, '');
}

/** What the API answers to a write: the scope as it is now. */
export type Written = Pick<ScopeDto, 'transport' | 'status'> & { scope: string };

export interface TestMail {
    to: string;
    from?: string;
    /** The transport to try instead of the saved one (not saved yet) */
    transport?: TransportBody;
}

/** The calls of the mailer page: one function for each thing it asks of the server. A scope is named by its `segment`. */
export function createApi(fetcher: Fetcher, failed: string, base: string) {
    const target = (segment: string): string => `${base}/transports/${encodeURIComponent(segment)}`;

    return {
        data: () => request<MailerData>(fetcher, 'GET', `${base}/data`, undefined, failed),
        save: (segment: string, body: TransportBody) => request<Written>(fetcher, 'PUT', target(segment), body, failed),
        remove: (segment: string) => request<Written>(fetcher, 'DELETE', target(segment), undefined, failed),
        test: (segment: string, mail: TestMail) => request<{ ok: boolean; to: string; from: string }>(fetcher, 'POST', `${target(segment)}/test`, mail, failed),
    };
}

export type Api = ReturnType<typeof createApi>;
export type { ApiResult };
