# بستهٔ خودکارسازی و کنترل انتشار RateMatic

این مخزن سورس افزونهٔ RateMatic و خط لولهٔ کنترل کیفیت و ساخت بستهٔ انتشار را نگه‌داری می‌کند. خط لوله حذف زیرسیستم تجاری قدیمی، نحو PHP، تست‌های قرارداد، اجرای WordPress Playground و Playwright، و ساخت ZIP را بررسی می‌کند.

## ساختار

- `formula-price-sync/`: سورس افزونهٔ WooCommerce نسخهٔ 2.0.0.
- `blueprint.json`: محیط WordPress 6.8، PHP 8.4 و زبان فارسی؛ افزونه از مسیر مخزن mount و فعال می‌شود.
- `.github/workflows/ratematic-release-gate.yml`: workflow روی push به `main` و `release/**`، pull request و اجرای دستی.
- `scripts/remove-licensing-check.sh`: شکست قطعی در صورت باقی‌ماندن فایل یا ارجاع به زیرسیستم تجاری حذف‌شده.
- `scripts/build-release-zip.sh`: ساخت ZIP تمیز در `dist/`، بدون فایل‌های توسعه.
- `tests/automation/`: تست قرارداد حذف گیت، ایمنی تنظیمات/صف و ساخت بسته.
- `tests/e2e/`: تست مرورگر با Playwright و lockfile برای نصب تکرارپذیر.
- `tests/phpunit/`: محل تست‌های PHPUnit در صورت افزودن پیکربندی پروژه.

## اجرای محلی

```bash
python3 -m unittest discover -s tests/automation -v
bash scripts/remove-licensing-check.sh
bash scripts/build-release-zip.sh
```

برای اجرای تست E2E محلی به Node.js 24.18 یا جدیدتر و npm نسخهٔ 12.2.3 نیاز است؛ workflow همین نسخهٔ npm را نصب و CLI نسخهٔ 3.1.73 را با `npm exec` اجرا می‌کند. وابستگی‌های مرورگر در مسیر `tests/e2e/` با `npm ci` و سپس `npx playwright install chromium` نصب می‌شوند.

## GitHub Actions و انتشار

هر اجرا ابتدا حذف کامل زیرسیستم تجاری قدیمی و صحت PHP را کنترل می‌کند، تست‌های قرارداد را اجرا می‌کند و در صورت پیکربندی‌شدن PHPUnit را نیز می‌گذراند. سپس Node.js 24.18 و npm 12.2.3 را تنظیم می‌کند و CLI نسخهٔ ثابت Playground را با سورس افزونه در مسیر استاندارد WordPress اجرا می‌کند؛ آمادگی سرور بررسی و تست Playwright اجرا می‌شود. شکست هر مرحله اجرای workflow را ناموفق می‌کند؛ هیچ ورودی استثنا یا مسیر عبور از گیت وجود ندارد.

پس از موفقیت همهٔ گیت‌ها، artifact با نام `formula-price-sync-release` در اجرای GitHub Actions ساخته می‌شود. artifact باید شامل `dist/formula-price-sync-2.0.0.zip` باشد؛ فایل‌های `dist/` فقط خروجی ساخت هستند و نباید به مخزن commit شوند.
