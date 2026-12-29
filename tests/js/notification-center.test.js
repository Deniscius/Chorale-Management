import test from 'node:test';
import assert from 'node:assert/strict';
import { shouldPoll } from '../../resources/js/notification-center.js';

test('un onglet caché ou oublié ne garde pas le serveur éveillé', () => {
    const now = 10_000_000;
    assert.equal(shouldPoll(false, now - 60_000, now), true);
    assert.equal(shouldPoll(true, now - 60_000, now), false);
    assert.equal(shouldPoll(false, now - 11 * 60_000, now), false);
});
