import assert from 'node:assert/strict';
import test from 'node:test';
import { formSteps } from '../../resources/js/form-steps.js';

const setup = (phone) => {
    globalThis.window = { matchMedia: () => ({ matches: phone }) };
    const form = formSteps();
    form.titles = ['Un', 'Deux'];
    form.next = () => { form.step++; };
    form.$nextTick = () => {};
    return form;
};
const press = (field = {}) => ({ prevented: false, defaultPrevented: false, preventDefault() { this.prevented = true; }, target: { tagName: 'INPUT', getAttribute: () => null, ...field } });

test('Enter continues on a phone and submits normally on a computer or in the last step', () => {
    let form = setup(true), event = press();
    form.enter(event);
    assert.equal(form.step, 1);
    assert.equal(event.prevented, true);
    event = press();
    form.enter(event);
    assert.equal(event.prevented, false);
    form = setup(false);
    event = press();
    form.enter(event);
    assert.equal(event.prevented, false);
});

test('Enter keeps its meaning in long text and searchable lists', () => {
    const form = setup(true);
    form.enter(press({ tagName: 'TEXTAREA' }));
    form.enter(press({ getAttribute: () => 'combobox' }));
    assert.equal(form.step, 0);
});

test('a mistake opens the step that holds its field', () => {
    const form = setup(true);
    form.reveal({ closest: () => ({ dataset: { formStep: 'Deux' } }) });
    assert.equal(form.step, 1);
    form.reveal({ closest: () => null });
    assert.equal(form.step, 1);
});

test('the enclosing window keeps its own state', () => {
    const form = formSteps();
    assert.ok(Object.hasOwn(form, 'root') && Object.hasOwn(form, 'removeHook'));
});
