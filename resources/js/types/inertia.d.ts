import type { SharedPageProps as HomeFlowSharedPageProps } from './index';

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: HomeFlowSharedPageProps;
    }
}
