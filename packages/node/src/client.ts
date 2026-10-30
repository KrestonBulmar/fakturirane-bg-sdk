import { FakturiraneDocumentsApi } from './documents-api';
import { errorMiddleware } from './errors';
import {
    CompaniesApi,
    Configuration,
    ContractorsApi,
    CountriesApi,
    CurrenciesApi,
    DocumentEmailBatchesApi,
    GoodsApi,
    OwnedApi,
    ReportsApi,
    UnitsApi,
    type FetchAPI,
} from './generated';
import {
    createTransport,
    defaultSleep,
    resolveRetry,
    resolveTimeout,
    type RateLimit,
    type RetryOptions,
} from './transport';

export const DEFAULT_BASE_URL = 'https://fakturirane.bg';

export interface ClientOptions {
    /** Personal API token (`pt_…`) created in the profile. */
    token: string;
    /** API origin; the operation paths already contain `/api/v2`. Default `https://fakturirane.bg`. */
    baseUrl?: string;
    /** Custom fetch implementation. Default: the global `fetch`. */
    fetch?: FetchAPI;
    /** Response language (`Accept-Language`). The API answers in Bulgarian by default. */
    language?: 'bg' | 'en';
    /** Retry bounds for 429/503 responses, or `false` to never retry. */
    retry?: RetryOptions | false;
    /**
     * Time limit of one request attempt, in milliseconds. Default 120 000. Connecting is limited
     * separately by the fetch implementation (10 s for the built-in Node.js fetch).
     */
    timeoutMs?: number;
    /** Waits between retries; replace it in tests. */
    sleep?: (milliseconds: number) => Promise<void>;
}

/** The fakturirane.bg API v2 client: the generated API classes, preconfigured. */
export class FakturiraneClient {
    readonly companies: CompaniesApi;
    readonly contractors: ContractorsApi;
    readonly countries: CountriesApi;
    readonly currencies: CurrenciesApi;
    readonly documentEmailBatches: DocumentEmailBatchesApi;
    readonly documents: FakturiraneDocumentsApi;
    readonly goods: GoodsApi;
    readonly owned: OwnedApi;
    readonly reports: ReportsApi;
    readonly units: UnitsApi;

    #rateLimit: RateLimit | undefined;

    constructor(options: ClientOptions) {
        if (typeof options.token !== 'string' || options.token.trim() === '') {
            throw new TypeError('A personal API token is required.');
        }

        const fetchImplementation = options.fetch ?? globalThis.fetch;

        if (typeof fetchImplementation !== 'function') {
            throw new TypeError(
                'No fetch implementation is available; pass one as options.fetch.',
            );
        }

        const configuration = new Configuration({
            basePath: (options.baseUrl ?? DEFAULT_BASE_URL).replace(/\/+$/, ''),
            accessToken: options.token,
            headers:
                options.language === undefined
                    ? undefined
                    : { 'Accept-Language': options.language },
            fetchApi: createTransport({
                fetch: fetchImplementation,
                retry: resolveRetry(options.retry),
                timeoutMs: resolveTimeout(options.timeoutMs),
                sleep: options.sleep ?? defaultSleep,
                onRateLimit: (rateLimit) => {
                    this.#rateLimit = rateLimit;
                },
            }),
            middleware: [errorMiddleware],
        });

        this.companies = new CompaniesApi(configuration);
        this.contractors = new ContractorsApi(configuration);
        this.countries = new CountriesApi(configuration);
        this.currencies = new CurrenciesApi(configuration);
        this.documentEmailBatches = new DocumentEmailBatchesApi(configuration);
        this.documents = new FakturiraneDocumentsApi(configuration);
        this.goods = new GoodsApi(configuration);
        this.owned = new OwnedApi(configuration);
        this.reports = new ReportsApi(configuration);
        this.units = new UnitsApi(configuration);
    }

    /** The `RateLimit-*` headers of the latest response that carried them. */
    get rateLimit(): RateLimit | undefined {
        return this.#rateLimit;
    }
}

export function createClient(options: ClientOptions): FakturiraneClient {
    return new FakturiraneClient(options);
}
