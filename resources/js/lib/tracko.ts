export interface TrackoBoard {
    workspace_id: string;
    workspace_name: string;
    campaign_id: string;
    campaign_name: string;
    board_id: string;
    board_name: string;
    board_type: string;
}

export function flattenTrackoBoards(projects: unknown): TrackoBoard[] {
    if (!Array.isArray(projects)) {
        return [];
    }

    const result: TrackoBoard[] = [];

    for (const workspace of projects) {
        if (!workspace || typeof workspace !== 'object') {
            continue;
        }

        const workspaceRecord = workspace as Record<string, unknown>;
        const campaigns = Array.isArray(workspaceRecord.campaigns) ? workspaceRecord.campaigns : [];

        for (const campaign of campaigns) {
            if (!campaign || typeof campaign !== 'object') {
                continue;
            }

            const campaignRecord = campaign as Record<string, unknown>;
            const campaignBoards = Array.isArray(campaignRecord.boards) ? campaignRecord.boards : [];

            for (const board of campaignBoards) {
                if (!board || typeof board !== 'object') {
                    continue;
                }

                const boardRecord = board as Record<string, unknown>;

                result.push({
                    workspace_id: String(workspaceRecord.id ?? ''),
                    workspace_name: String(workspaceRecord.name ?? 'Workspace'),
                    campaign_id: String(campaignRecord.id ?? ''),
                    campaign_name: String(campaignRecord.name ?? 'Campaign'),
                    board_id: String(boardRecord.id ?? ''),
                    board_name: String(boardRecord.name ?? 'Board'),
                    board_type: String(boardRecord.type ?? ''),
                });
            }
        }
    }

    return result;
}
