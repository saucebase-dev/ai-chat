import { expect, type Page } from '@playwright/test';

export const helper = String.raw`Modules\AiChat\Tests\Support\AiChatTestHelper`;

/** A demo by its name in the picker (test mode offers the demos as models). */
export async function pickDemo(page: Page, name: string): Promise<void> {
    await page.getByTestId('chat-model').click();
    await page
        .getByRole('option', { name: `Demo: ${name}`, exact: true })
        .click();
}

/** Sends a question and waits until its reply has finished. */
export async function ask(page: Page, text: string): Promise<void> {
    const replies = page.getByTestId('chat-message-assistant');
    const before = await replies.count();

    await page.getByTestId('chat-input').fill(text);
    await page.getByTestId('chat-send').click();
    await expect(replies).toHaveCount(before + 1, { timeout: 30_000 });
    await expect(page.locator('[aria-busy="false"]')).toHaveCount(1, {
        timeout: 30_000,
    });
}

/** The chat page's own list panel (`ai-chat.sessions` = page). */
export const panel = (page: Page) => page.getByTestId('chat-panel');

/** Pins or unpins a listed chat, with the button its row shows on hover. */
export async function togglePin(page: Page, id: string): Promise<void> {
    const pin = panel(page).getByTestId(`chat-pin-${id}`);

    await page.mouse.move(0, 0);
    await expect(pin).toHaveCSS('opacity', '0');
    await panel(page).getByTestId(`chat-session-${id}`).hover();
    await expect(pin).toHaveCSS('opacity', '1');
    await pin.click();
}

/** Opens a listed chat's "…" menu. */
export async function chatMenu(page: Page, id: string): Promise<void> {
    await panel(page).getByTestId(`chat-session-${id}`).hover();
    await panel(page).getByTestId(`chat-options-${id}`).click();
}
