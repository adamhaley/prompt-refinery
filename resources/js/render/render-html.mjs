import { readFile } from 'node:fs/promises';
import { chromium } from 'playwright';

const usage = 'Usage: render-html.mjs <inputHtmlPath> <outputPngPath> <width> <height> <deviceScaleFactor>';

function parsePositiveNumber(value, name) {
    const number = Number(value);

    if (!Number.isFinite(number) || number <= 0) {
        throw new Error(`Invalid ${name}: ${value}`);
    }

    return number;
}

async function main(args) {
    if (args.length !== 5) {
        throw new Error(usage);
    }

    const [inputHtmlPath, outputPngPath, widthArg, heightArg, scaleArg] = args;
    const width = Math.round(parsePositiveNumber(widthArg, 'width'));
    const height = Math.round(parsePositiveNumber(heightArg, 'height'));
    const deviceScaleFactor = parsePositiveNumber(scaleArg, 'deviceScaleFactor');

    const html = await readFile(inputHtmlPath, 'utf8');
    const browser = await chromium.launch({ headless: true });

    try {
        const context = await browser.newContext({
            viewport: { width, height },
            deviceScaleFactor,
        });
        const page = await context.newPage();

        await page.setContent(html, { waitUntil: 'networkidle' });
        await page.screenshot({ path: outputPngPath, fullPage: false, type: 'png' });
    } finally {
        await browser.close();
    }
}

main(process.argv.slice(2)).catch((error) => {
    process.stderr.write(`${error?.stack ?? error}\n`);
    process.exit(1);
});
