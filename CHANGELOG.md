# Changelog

## Unreleased

- Pay URL uses the store frontend URL, is only returned while the order awaits payment, and reuses an existing payment token.
- Requires `magento/module-store` and `mollie/magento2` ^3.2.
- Test bootstrap registers the core package namespace.

## 0.1.0

- Pay URL provider for Mollie payment methods in the ACP agentic checkout hosted payment handler.
