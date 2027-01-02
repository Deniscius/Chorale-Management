import assert from 'node:assert/strict';
import test from 'node:test';
import { confirmDialog } from '../../resources/js/confirm-dialog.js';

const open = (isConnected = true) => {
    const sent = [];
    const dialog = confirmDialog();
    dialog.show({ target: { isConnected, dispatchEvent: (event) => sent.push(event.type) }, detail: { title: 'Supprimer' } });
    return { dialog, sent };
};

test('accepting answers the original button once and closes', () => {
    const { dialog, sent } = open();
    dialog.accept();
    dialog.accept();
    assert.deepEqual(sent, ['confirm-accepted']);
    assert.equal(dialog.request, null);
});

test('cancelling never runs the action', () => {
    const { dialog, sent } = open();
    dialog.close();
    assert.deepEqual(sent, []);
});

test('a button removed meanwhile does not run its action', () => {
    const { dialog, sent } = open(false);
    dialog.accept();
    assert.deepEqual(sent, []);
});
