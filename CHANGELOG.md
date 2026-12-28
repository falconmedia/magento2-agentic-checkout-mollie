# Changelog

## 0.1.2 - 2026-12-28

- Works with `falconmedia/magento2-agentic-checkout` 0.3.

## 0.1.1 - 2026-12-06

- Pay URL uses the store frontend URL, is only returned while the order awaits payment, and reuses an existing payment token.
- Requires `magento/module-store` and `mollie/magento2` ^3.2.
- Test bootstrap registers the core package namespace.
- Works with `falconmedia/magento2-agentic-checkout` 0.1 and 0.2.

## 0.1.0

- Pay URL provider for Mollie payment methods in the ACP agentic checkout hosted payment handler.
