import {runListAction} from './runListAction';

const context = () => ({report: jest.fn(), refresh: jest.fn(async () => undefined), clearSelection: jest.fn()});

describe('runListAction', () => {
    it('reports the counted reply, clears the selection and reloads when nothing failed', async () => {
        const pageContext = context();
        const onDone = jest.fn();

        await runListAction(
            {run: async () => ({errors: [], successes: [1, 2]}), ids: [1, 2], label: 'Trash', onDone},
            pageContext
        );

        expect(onDone).toHaveBeenCalled();
        expect(pageContext.report).toHaveBeenCalledWith({changed: 2, failed: 0}, 'Trash');
        expect(pageContext.clearSelection).toHaveBeenCalled();
        expect(pageContext.refresh).toHaveBeenCalled();
    });

    it('keeps the selection when a record failed, and counts a thrown error as a failure', async () => {
        const pageContext = context();

        await runListAction(
            {
                run: async () => {
                    throw new Error('Nope');
                },
                ids: [1],
                label: 'Delete',
            },
            pageContext
        );

        expect(pageContext.report).toHaveBeenCalledWith({changed: 0, failed: 1, message: 'Nope'}, 'Delete');
        expect(pageContext.clearSelection).not.toHaveBeenCalled();
        expect(pageContext.refresh).toHaveBeenCalled();
    });

    it('points out the records the reply names, after the reload, when the action asks for it', async () => {
        const calls: string[] = [];
        const pageContext = {
            ...context(),
            refresh: jest.fn(async () => void calls.push('refresh')),
            highlight: jest.fn(() => void calls.push('highlight')),
        };
        const run = async () => ({errors: [], successes: [99]});

        await runListAction({run, ids: [1], label: 'Duplicate'}, pageContext);

        expect(pageContext.highlight).not.toHaveBeenCalled();
        calls.length = 0;

        await runListAction({run, ids: [1], label: 'Duplicate', highlightsResult: true}, pageContext);

        expect(pageContext.highlight).toHaveBeenCalledWith(['99']);
        expect(calls).toEqual(['refresh', 'highlight']);
    });
});
