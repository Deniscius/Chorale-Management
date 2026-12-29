// x-choice keeps short lists native and turns long ones into a searchable combobox.
// Role queries ignore the hidden native select, so this targets what a person uses.
export async function choose(scope, label, text) {
    const field = scope.getByRole('combobox', { name: label, exact: true });
    await field.waitFor();
    if (await field.evaluate((element) => element.tagName === 'SELECT')) {
        await field.selectOption({ label: text });
        return;
    }
    await field.fill(text);
    await scope.getByRole('option', { name: text, exact: true }).click();
}
