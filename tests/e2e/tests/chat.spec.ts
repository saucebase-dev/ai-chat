import { expect, test } from '@e2e/fixtures';
import { ask, pickDemo } from '../helpers';

// The conversation itself: what a reply shows, and what the reader can do with it.
test.describe('Chat', () => {
    // Off by default, as anywhere: each test turns test mode on, so the demo provider
    // answers and nothing reaches a paid API.
    test.beforeEach(async ({ laravel, credentials, loginAs, page }) => {
        await laravel.config('ai-chat.test_mode', true);
        await loginAs(credentials.user);
        await page.goto('/chat');
    });

    test('a question gets a streamed reply and the chat its own URL', async ({
        page,
    }) => {
        await expect(page.getByTestId('chat-empty')).toBeVisible();

        await ask(page, 'Hello');

        await expect(page.getByTestId('chat-message-user')).toContainText(
            'Hello',
        );
        // The `reply` demo, the picker's default in test mode.
        await expect(page.getByTestId('chat-message-assistant')).toContainText(
            'running in test mode',
        );
        await expect(page).toHaveURL(/\/chat\/[0-9a-f-]{36}$/);
        await expect(page.getByTestId('chat-empty')).toHaveCount(0);
    });

    test('a suggestion asks it straight away', async ({ page }) => {
        await page
            .getByTestId('chat-suggestions')
            .getByRole('button')
            .first()
            .click();

        await expect(page.getByTestId('chat-message-user')).toHaveCount(1);
        await expect(page.getByTestId('chat-message-assistant')).toHaveCount(1);
    });

    test('the steps before a reply open onto their detail', async ({
        page,
    }) => {
        await pickDemo(page, 'Steps');
        await ask(page, 'Show the steps');

        const steps = page.getByTestId('chat-steps');
        await expect(steps).toContainText('Looked up your account');

        // Closed until asked: the reply never moves under the reader.
        await expect(steps.locator('pre')).toHaveCount(0);
        await steps.getByText('Looked up your account').click();
        await expect(steps.locator('pre').first()).toBeVisible();
    });

    test('a thought stays closed while it streams, and opens on a click', async ({
        page,
    }) => {
        await pickDemo(page, 'Thinking');
        await ask(page, 'Think it over');

        const thought = page.getByTestId('chat-steps').getByText('Thought');
        await expect(thought).toBeVisible();
        await thought.click();
        await expect(
            page.getByTestId('chat-steps').locator('p').first(),
        ).toBeVisible();
    });

    test('code is highlighted, with a copy button', async ({ page }) => {
        await pickDemo(page, 'Code');
        await ask(page, 'Show me code');

        const code = page.getByTestId('chat-code').first();
        await expect(code).toBeVisible();
        await expect(
            code.getByRole('button', { name: 'Copy code' }),
        ).toBeVisible();
        // Highlighted: shiki's tokens carry their colours as CSS variables.
        await expect(
            code.locator('span[style*="--shiki-light"]').first(),
        ).toBeVisible();
    });

    test('a long code block opens in the side panel', async ({ page }) => {
        await pickDemo(page, 'Artifact');
        await ask(page, 'Write the whole file');

        await page.getByTestId('chat-code-open').first().click();
        const artifact = page.getByTestId('chat-artifact');
        await expect(artifact).toBeVisible();
        await expect(
            artifact.locator('[data-slot="code-block-line"]').first(),
        ).toBeVisible();

        await page.getByTestId('chat-artifact-close').click();
        await expect(artifact).toHaveCount(0);
    });

    test('a generated image shows, and opens large in the side panel', async ({
        page,
    }) => {
        await pickDemo(page, 'Image');
        await ask(page, 'Draw a lighthouse');

        const image = page.getByTestId('chat-image').first();
        await expect(image).toBeVisible();
        // The file is served, not only referenced.
        await expect
            .poll(() =>
                image.evaluate((img: HTMLImageElement) => img.naturalWidth),
            )
            .toBeGreaterThan(0);

        await page
            .getByTestId('chat-image-card')
            .first()
            .getByRole('button')
            .first()
            .click();
        await expect(
            page.getByTestId('chat-artifact').locator('img'),
        ).toBeVisible();
    });

    test('cited sources show under the reply', async ({ page }) => {
        await pickDemo(page, 'Sources');
        await ask(page, 'What is new in Laravel?');

        await expect(page.getByTestId('chat-source')).not.toHaveCount(0);
        await expect(page.getByTestId('chat-source').first()).toHaveAttribute(
            'href',
            /^https:\/\//,
        );
    });

    test('a provider failure says so, in words of its own, and can be tried again', async ({
        page,
    }) => {
        await pickDemo(page, 'Failure');
        await page.getByTestId('chat-input').fill('Hello');
        await page.getByTestId('chat-send').click();

        const error = page.getByTestId('chat-error');
        await expect(error).toContainText('could not be reached');
        // The provider's own message (and its account details) never reach the page.
        await expect(error).not.toContainText('org-EXAMPLE');
        await expect(
            error.getByRole('button', { name: 'Try again' }),
        ).toBeVisible();
    });

    test('Stop ends a reply and keeps what had come', async ({ page }) => {
        await pickDemo(page, 'Long');
        await page.getByTestId('chat-input').fill('Tell me everything');
        await page.getByTestId('chat-send').click();

        // Once the first words are in.
        const reply = page.getByTestId('chat-message-assistant');
        await expect(reply.locator('p').first()).toBeVisible({
            timeout: 30_000,
        });
        await page.getByTestId('chat-stop').click();

        await expect(page.getByTestId('chat-send')).toBeVisible();
        await expect(reply).toHaveCount(1);
        await expect(reply.locator('p').first()).toBeVisible();
    });

    test('Ask again replaces the last reply', async ({ page }) => {
        await ask(page, 'Hello');

        await page.getByTestId('chat-message-assistant').hover();
        await page.getByTestId('chat-retry').click();
        await expect(page.locator('[aria-busy="false"]')).toHaveCount(1, {
            timeout: 30_000,
        });

        await expect(page.getByTestId('chat-message-user')).toHaveCount(1);
        await expect(page.getByTestId('chat-message-assistant')).toHaveCount(1);

        // Stored once: the reloaded chat has the one turn too.
        await page.reload();
        await expect(page.getByTestId('chat-message-assistant')).toHaveCount(1);
    });

    test('a reloaded chat shows its messages again', async ({ page }) => {
        await ask(page, 'Remember this');
        await expect(page).toHaveURL(/\/chat\/[0-9a-f-]{36}$/);

        await page.reload();

        await expect(page.getByTestId('chat-message-user')).toContainText(
            'Remember this',
        );
        await expect(page.getByTestId('chat-message-assistant')).toHaveCount(1);
    });
});

test('guests are sent to sign in', async ({ page }) => {
    await page.goto('/chat');

    await expect(page).toHaveURL(/\/auth\/login/);
});
