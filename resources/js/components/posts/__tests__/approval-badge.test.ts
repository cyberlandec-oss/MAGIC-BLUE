import { describe, expect, it } from 'vitest';

import { showsApproval } from '../approval-badge';

describe('showsApproval', () => {
    it('shows where an unpublished post stands with the client', () => {
        expect(showsApproval('pending', 'draft')).toBe(true);
        expect(showsApproval('approved', 'scheduled')).toBe(true);
        expect(showsApproval('outdated', 'missed')).toBe(true);
    });

    it('stays out of the way without an approval or once published', () => {
        expect(showsApproval(null, 'draft')).toBe(false);
        expect(showsApproval(undefined, 'draft')).toBe(false);
        expect(showsApproval('approved', 'published')).toBe(false);
    });
});
