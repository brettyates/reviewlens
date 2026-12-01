/**
 * The conversations this browser started, per subject, kept in localStorage (there's no
 * login). Storage can be unavailable (private mode), so every access is guarded.
 */
export type SavedConversation = {
    uuid: string;
    question: string;
    at: string;
};

const key = (subjectId: number) => `reviewlens:conversations:${subjectId}`;

export function savedConversations(subjectId: number): SavedConversation[] {
    try {
        const raw = window.localStorage.getItem(key(subjectId));
        const parsed: unknown = raw === null ? [] : JSON.parse(raw);

        return Array.isArray(parsed)
            ? parsed.filter(
                  (item): item is SavedConversation =>
                      typeof item === 'object' &&
                      item !== null &&
                      typeof (item as SavedConversation).uuid === 'string' &&
                      typeof (item as SavedConversation).question === 'string',
              )
            : [];
    } catch {
        return [];
    }
}

export function rememberConversation(
    subjectId: number,
    conversation: SavedConversation,
): void {
    try {
        const others = savedConversations(subjectId).filter(
            (item) => item.uuid !== conversation.uuid,
        );
        window.localStorage.setItem(
            key(subjectId),
            JSON.stringify([conversation, ...others].slice(0, 20)),
        );
    } catch {
        // Storage unavailable: the conversation is still reachable by its URL.
    }
}
