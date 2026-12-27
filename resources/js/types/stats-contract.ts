/**
 * A compile-time check, never imported by the app: the analytics
 * pipeline's example payload (which its own tests check the real output
 * against) must fit the Stats type the page reads. If the pipeline drops
 * or renames a field the page uses, or changes its type, types:check
 * fails here.
 */
import example from '../../../analytics/tests/fixtures/stats_snapshot.json';
import type { Stats } from '@/types/stats';

export const pipelineExampleFitsTheStatsPage: Stats = example;
