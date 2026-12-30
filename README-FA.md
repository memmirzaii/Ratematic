# بستهٔ خودکارسازی و کنترل انتشار نرخ‌ماتیک (formula-price-sync)

این مخزن شامل سورس افزونه و خط لولهٔ اعتبارسنجی GitHub Actions است. خط لوله، حذف بودن زیرسیستم لایسنس تجاری را بررسی می‌کند، نحو PHP را اعتبارسنجی می‌کند، تست‌های قرارداد اتوماسیون را اجرا می‌کند، محیط WordPress Playground را برای تست smoke/E2E بالا می‌آورد و در پایان ZIP انتشار می‌سازد.

## محتویات

- `formula-price-sync/`: سورس افزونهٔ RateMatic نسخهٔ 2.0.0
- `blueprint.json`: محیط WordPress 6.8 و PHP 8.4 با زبان فارسی (`fa_IR`)
- `.github/workflows/ratematic-release-gate.yml`: گیت CI روی push، pull request و اجرای دستی
- `scripts/remove-licensing-check.sh`: شکست در صورت باقی‌ماندن فایل یا ارجاع به سیستم لایسنس تجاری
- `scripts/build-release-zip.sh`: ساخت ZIP تمیز افزونه در `dist/`
- `tests/automation/`: تست رفتار گیت و بستهٔ انتشار
- `tests/e2e/`: تست smoke با Playwright
- `tests/phpunit/`: محل تست‌های PHPUnit در صورت افزودن پیکربندی PHPUnit

## اجرای محلی

```bash
python3 -m unittest discover -s tests/automation -v
bash scripts/remove-licensing-check.sh
bash scripts/build-release-zip.sh
```

برای تست‌های مرورگر، وابستگی‌های E2E را از مسیر `tests/e2e/` با `npm ci` نصب کنید. اجرای کامل WordPress و Playwright با GitHub Actions انجام می‌شود.

## انتشار و GitHub Actions

1. نگه‌داری کنید که پوشهٔ `formula-price-sync/` فاقد `includes/Licensing/` و ارجاعات باقیمانده باشد.
2. تغییرات را به شاخهٔ `main` یا `release/*` push کنید یا یک pull request باز کنید؛ workflow به‌طور خودکار گیت‌ها و تست‌ها را اجرا می‌کند.
3. پس از موفقیت workflow، artifact با نام `formula-price-sync-release` را از صفحهٔ اجرای GitHub Actions دریافت کنید.

گیت‌های لایسنس قابل دور زدن نیستند؛ اگر بررسی شکست خورد، سورس باید اصلاح شود و workflow دوباره اجرا شود.
