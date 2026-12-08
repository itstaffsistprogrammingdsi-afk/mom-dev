import { chromium } from 'playwright-core';

const base = process.env.SMOKE_BASE ?? 'http://127.0.0.1:8100';
const chrome = process.env.SMOKE_CHROME ?? 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const password = 'SmokePass-12345';
const newPassword = 'SmokeNewPass-67890';
const marker = `SMOKE-${Date.now()}`;

const browser = await chromium.launch({ executablePath: chrome, headless: true });
const page = await browser.newPage({ viewport: { width: 1440, height: 1000 } });

function assert(condition, message) {
    if (!condition) {
        throw new Error(message);
    }
}

async function unlock(passwordToTry) {
    const dialog = page.locator('[role="dialog"]');

    await dialog.waitFor({ state: 'visible' });
    await dialog.locator('#e2e-unlock-password').fill(passwordToTry);
    await dialog.locator('[data-testid="e2e-unlock-submit"]').click();
}

try {
    await page.goto(`${base}/login`, { waitUntil: 'networkidle' });
    await page.fill('input[type="email"]', 'admin@mom.test');
    await page.fill('input[type="password"]', 'password');
    await Promise.all([page.waitForURL(/dashboard|notulen/), page.click('button[type="submit"]')]);

    await page.goto(`${base}/notulen/buat`, { waitUntil: 'networkidle' });
    await page.locator('#title').fill(`Smoke Enkripsi ${Date.now()}`);
    await page.getByRole('tab', { name: 'Docs' }).click();
    await page.waitForSelector('.ProseMirror');

    await page.locator('#e2e-enabled').check();
    await page.locator('#e2e-password').fill(password);
    await page.locator('#e2e-confirm').fill(password);
    await page.locator('button[type="submit"]').first().click();
    await page.waitForURL(/\/notulen\/\d+$/);

    const meetingId = Number(page.url().match(/\/notulen\/(\d+)$/)?.[1]);
    assert(Number.isInteger(meetingId), 'Meeting id not found in URL.');

    await page.locator('[data-testid="e2e-badge"]').waitFor({ state: 'visible' });
    await page.waitForSelector('.ProseMirror');
    console.log('create + cached unlock: ok');

    await page.reload({ waitUntil: 'networkidle' });
    await page.locator('[data-testid="e2e-lock-panel"]').waitFor({ state: 'visible' });
    await page.locator('[data-testid="e2e-unlock-open"]').click();

    await unlock('password-yang-salah');
    await page.locator('[data-testid="e2e-unlock-error"]').waitFor({ state: 'visible' });
    console.log('wrong password rejected: ok');

    await page.locator('[role="dialog"] #e2e-unlock-password').fill(password);
    await page.locator('[data-testid="e2e-unlock-submit"]').click();
    await page.waitForSelector('.ProseMirror');
    console.log('unlock after reload: ok');

    await page.goto(`${base}/notulen/${meetingId}/sunting`, { waitUntil: 'networkidle' });
    await page.locator('[role="dialog"]').waitFor({ state: 'visible' });
    await unlock(password);
    await page.waitForSelector('.ProseMirror');
    await page.waitForTimeout(1200);

    await page.locator('.ProseMirror').click();
    await page.keyboard.press('Control+End');
    await page.keyboard.type(` ${marker}`);

    const autosave = await page.waitForResponse(
        (response) => response.url().includes(`/notulen/${meetingId}/autosave`) && response.request().method() === 'PATCH',
        { timeout: 20000 },
    );
    assert(autosave.status() === 200, `Autosave failed with ${autosave.status()}.`);
    console.log('encrypted autosave: ok');

    await page.reload({ waitUntil: 'networkidle' });
    await unlock(password);
    await page.waitForSelector('.ProseMirror');
    assert((await page.locator('.ProseMirror').innerText()).includes(marker), 'Autosaved marker not found after reload.');
    console.log('reload + decrypt saved content: ok');

    await page.locator('[data-testid="e2e-change-password"]').click();
    const changeDialog = page.locator('[role="dialog"]');
    await changeDialog.waitFor({ state: 'visible' });
    await changeDialog.locator('#e2e-new-password').fill(newPassword);
    await changeDialog.locator('#e2e-confirm-new-password').fill(newPassword);
    await changeDialog.locator('[data-testid="e2e-change-password-submit"]').click();
    await changeDialog.waitFor({ state: 'hidden', timeout: 20000 });
    console.log('password change: ok');

    await page.goto(`${base}/notulen/${meetingId}`, { waitUntil: 'networkidle' });
    await page.locator('[data-testid="e2e-lock-panel"]').waitFor({ state: 'visible' });
    await page.locator('[data-testid="e2e-unlock-open"]').click();
    await unlock(password);
    await page.locator('[data-testid="e2e-unlock-error"]').waitFor({ state: 'visible' });
    await page.locator('[role="dialog"] #e2e-unlock-password').fill(newPassword);
    await page.locator('[data-testid="e2e-unlock-submit"]').click();
    await page.waitForSelector('.ProseMirror');
    console.log('old password rejected, new password accepted: ok');

    assert((await page.getByText(/Resume AI|AI summary/i).count()) === 0, 'AI section must be hidden.');
    assert((await page.getByText(/^Ekspor$|^Export$/).count()) === 0, 'Export button must be hidden.');
    assert((await page.getByText(/Kirim ke Tracko|Push to Tracko/i).count()) === 0, 'Tracko button must be hidden.');

    await page.locator('[data-testid="meeting-share"]').click();
    await page.locator('[role="dialog"]').waitFor({ state: 'visible' });
    assert((await page.getByText(/Lampirkan salinan PDF|Attach a PDF copy/i).count()) === 0, 'PDF share option must be hidden.');
    console.log('restricted actions hidden: ok');
    await page.keyboard.press('Escape');

    const secondMarker = `RESTORE-${Date.now()}`;

    await page.getByRole('button', { name: /Finalize minutes|Finalkan notulen/i }).first().click();
    const finalizeDialog = page.locator('[role="dialog"]');
    await finalizeDialog.waitFor({ state: 'visible' });
    await finalizeDialog.getByRole('button', { name: /Finalize minutes|Finalkan notulen/i }).click();
    await page.waitForResponse(
        (response) => response.url().includes(`/notulen/${meetingId}/finalkan`) && response.request().method() === 'POST',
        { timeout: 20000 },
    );
    await page.waitForLoadState('networkidle');

    await page.goto(`${base}/notulen/${meetingId}/sunting`, { waitUntil: 'networkidle' });
    await page.locator('[role="dialog"]').waitFor({ state: 'visible' });
    await unlock(newPassword);
    await page.waitForSelector('.ProseMirror');
    await page.waitForTimeout(1200);
    await page.locator('.ProseMirror').click();
    await page.keyboard.press('Control+End');
    await page.keyboard.type(` ${secondMarker}`);
    await page.locator('button[type="submit"]').first().click();
    await page.waitForResponse(
        (response) => response.url() === `${base}/notulen/${meetingId}` && response.request().method() === 'PATCH',
        { timeout: 20000 },
    );
    await page.waitForURL(new RegExp(`/notulen/${meetingId}$`), { timeout: 20000 });
    await page.waitForLoadState('networkidle');
    await page.waitForSelector('.ProseMirror');
    assert((await page.locator('.ProseMirror').innerText()).includes(secondMarker), 'Second marker not saved before restore.');

    const restoreButtons = page.getByRole('button', { name: /Pulihkan|Restore/i });
    assert((await restoreButtons.count()) >= 2, 'Expected at least two versions to restore.');
    await restoreButtons.nth(1).click();
    const restoreDialog = page.locator('[role="dialog"]');
    await restoreDialog.waitFor({ state: 'visible' });
    await restoreDialog.getByRole('button', { name: /Pulihkan versi|Restore version/i }).click();
    await page.waitForResponse(
        (response) => response.url().includes('/pulihkan') && response.request().method() === 'POST',
        { timeout: 20000 },
    );
    await page.waitForLoadState('networkidle');

    await page.waitForFunction(
        ({ firstMarker, secondMarker }) => {
            const content = document.querySelector('.ProseMirror')?.textContent ?? '';

            return content.includes(firstMarker) && !content.includes(secondMarker);
        },
        { firstMarker: marker, secondMarker },
        { timeout: 20000 },
    );

    const restoredText = await page.locator('.ProseMirror').innerText();
    assert(restoredText.includes(marker), 'Restored content must contain the finalized marker.');
    assert(!restoredText.includes(secondMarker), 'Restored content must not keep the pre-restore stale plaintext.');
    console.log('restore re-decrypts content: ok');

    console.log('smoke encryption: PASS');
} finally {
    await browser.close();
}
