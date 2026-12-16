---
title: Upgrade guide
description: Breaking changes between Nette API major versions from 1.x to 3.x and how to update your code. The guide from 3.x to 4.0, in development on master, is a page of its own.
---

<!--@include: ../UPGRADE.md-->

## FAQ

### Is there a guide for 2.x to 3.0?

Not a separate one. The breaking changes of 3.0.0 are the [BC] items in the [changelog](/changelog): `DefaultHandler` answers `404` instead of `400`, `ApiDecider` gets the DI container, and the output configurator and error handler must be registered as services.

### Is there a 4.0 to upgrade to?

Not released yet; 3.x is the current line. 4.0 is in development on `master` and needs PHP 8.4 or newer. Its breaking changes so far, such as `'auto'` CORS renamed to `'reflect-unsafe'` and off by default, are in the guide [Upgrade from 3.x to 4.0](/upgrade-4.0). A [4.0.0 milestone](https://github.com/tomaj/nette-api/milestone/9) is open for more; it has no release date yet, see [Versions of this documentation](/guide/versioning).

### Which PHP version does 3.x need?

PHP 8.3 or newer, see [Getting started](/guide/getting-started#requirements).
