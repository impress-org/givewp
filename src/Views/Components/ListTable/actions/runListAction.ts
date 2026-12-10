import type {ActionOutcome, ListActionContext} from '../ListTablePage/types';
import {normalizeActionResult} from '../adapters/normalizeActionResult';

/**
 * @since 4.21.0
 */
export type RunListActionArgs = {
    /** Calls the endpoint. Its reply, or the error it throws, is counted by `normalizeActionResult`. */
    run: () => Promise<unknown>;
    ids: Array<string | number>;
    /** The action name the result notices use. */
    label: string;
    /** The snackbar text when records changed, in place of the generic "updated" message. */
    successMessage?: string;
    /** The reply's `successes` are new records to point out once the list has reloaded. */
    highlightsResult?: boolean;
    /** Called once the request is done and before the result shows, for example to close a modal. */
    onDone?: () => void;
};

/**
 * Runs a list action the same way everywhere: calls the endpoint, reports what changed and what
 * failed, clears the selection when everything succeeded, reloads the list, and points out the new
 * records when the action makes some.
 *
 * @since 4.21.0
 */
export async function runListAction(
    {run, ids, label, successMessage, highlightsResult, onDone}: RunListActionArgs,
    {report, refresh, clearSelection, highlight}: ListActionContext
): Promise<void> {
    let outcome: ActionOutcome;
    let reply: {successes?: unknown} | undefined;

    try {
        reply = (await run()) as typeof reply;
        outcome = normalizeActionResult(reply, ids);
    } catch (error) {
        outcome = normalizeActionResult(error, ids);
    }

    if (outcome.changed > 0 && successMessage) {
        outcome = {...outcome, successMessage};
    }

    onDone?.();
    report(outcome, label);

    if (outcome.failed === 0 && !outcome.notice) {
        clearSelection();
    }

    await refresh();

    if (highlightsResult && Array.isArray(reply?.successes)) {
        highlight?.(reply.successes.map(String));
    }
}
