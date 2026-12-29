import test from 'node:test';
import assert from 'node:assert/strict';
import { actionError } from '../../resources/js/action-errors.js';

const page = message => () => ({ querySelector: () => message === null ? null : { textContent: ` ${message} ` } });

test('a refused action shows the explanation written by the application', () => {
    assert.deepEqual(actionError(422, '<html>', page('Rouvrez la fiche.')), { type: 'error', message: 'Rouvrez la fiche.' });
    assert.equal(actionError(409, '<html>', page('Déjà traité.')).message, 'Déjà traité.');
});

test('other refusals use a fixed sentence and never the raw page', () => {
    assert.match(actionError(404, '<html>', page('App\\Models\\Member')).message, /n’existe plus/);
    assert.match(actionError(403, '<html>', page('secret')).message, /rôle/);
    assert.equal(actionError(419).type, 'warning');
    assert.ok(actionError(422, '<html>', page(null)).message);
});

test('network and server failures invite to retry, successes stay silent', () => {
    assert.match(actionError(0).message, /connexion/);
    assert.match(actionError(503).message, /réessayez/);
    assert.equal(actionError(200), null);
});
