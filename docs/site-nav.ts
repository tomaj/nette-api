// Navigation and sidebars. Version 3.x is the current one and lives at the site root.
// When 4.x ships, the 3.x pages move under /3.x/ and get their own sidebar here (see guide/versioning).
import type { DefaultTheme } from 'vitepress'

export const currentVersion = '3.x'

type Labels = Record<string, string>

const en: Labels = {
  guide: 'Guide', examples: 'Examples', reference: 'Reference', faq: 'FAQ', changelog: 'Changelog', version: '3.x',
  start: 'Getting started', basics: 'Basics', concepts: 'Concepts', security: 'Security and traffic', docs: 'Documentation tools', more: 'More',
  'getting-started': 'Getting started', architecture: 'Architecture', handlers: 'Handlers', params: 'Input: params()', 'typed-input': 'Input: typed DTO', 'typed-input-body': 'Typed DTO: body and files', 'typed-input-conversion': 'Typed DTO: conversion and constraints', 'input-styles': 'params() and DTO side by side', outputs: 'Outputs and responses', 'pagination-guide': 'Pagination', caching: 'Caching and conditional requests', testing_guide: 'Testing your API',
  authorization: 'Authorization', 'nette-security': 'Roles and ACL (Nette Security)', 'rate-limit': 'Rate limiting', idempotency: 'Idempotency keys', cors: 'CORS', logging: 'Logging', errors: 'Error handling', 'problem-details': 'Problem Details (RFC 9457)', 'di-extension': 'DI extension', attributes: 'Attribute endpoints',
  openapi: 'OpenAPI', 'openapi-export': 'OpenAPI export and CI check', 'api-docs-ui': 'API docs UI', 'client-generation': 'Generating clients', console: 'Web console', 'tracy-panel': 'Debugging with Tracy', observability: 'Request IDs, metrics and tracing', links: 'Links and versions', versioning: 'Versions of this documentation',
  upgrade: 'Upgrade guide', 'upgrade-4': 'Upgrade 3.x to 4.0', contributing: 'Contributing', overview: 'Overview',
  'hello-world': 'Example: hello world', 'params-validation': 'Example: params and validation', auth: 'Example: authorization and rate limit', 'openapi-console': 'Example: OpenAPI and console', 'logging-errors': 'Example: logging and errors', 'cors-ex': 'Example: CORS', 'problem-details-ex': 'Example: Problem Details', 'di-extension-ex': 'Example: DI extension', 'attributes-ex': 'Example: attribute endpoints', 'openapi-snapshot': 'Example: OpenAPI snapshot', 'client-generation-ex': 'Example: client generation',
  layers: 'Layers', 'api-decider': 'ApiDecider and endpoints', presenter: 'ApiPresenter pipeline', middlewares: 'Middlewares (PSR-15)', contributte: 'Contributte integration', 'psr15-ex': 'Example: PSR-15 middlewares', 'nette-security-ex': 'Example: Nette Security roles and ACL', 'tracy-ex': 'Example: Tracy panel', 'observability-ex': 'Example: request IDs, metrics and tracing',
  'custom-authorization': 'Example: custom authorization', 'json-body': 'Example: JSON and raw body', 'file-upload': 'Example: file upload', 'typed-input-ex': 'Example: typed input', pagination: 'Example: pagination', etag: 'Example: ETag', versions: 'Example: API versions', 'rate-limit-ex': 'Example: rate limit', 'idempotency-ex': 'Example: idempotency', testing: 'Example: testing',
  deprecation: 'Endpoint deprecation and sunset', 'deprecation-ex': 'Example: deprecation',
}
const sk: Labels = {
  guide: 'Príručka', examples: 'Príklady', reference: 'Referencia', faq: 'Časté otázky', changelog: 'Changelog', version: '3.x',
  start: 'Začíname', basics: 'Základy', concepts: 'Koncepty', security: 'Bezpečnosť a prevádzka', docs: 'Dokumentačné nástroje', more: 'Ďalšie',
  'getting-started': 'Začíname', architecture: 'Architektúra', handlers: 'Handlery', params: 'Vstup: params()', 'typed-input': 'Vstup: typované DTO', 'typed-input-body': 'Typované DTO: telo a súbory', 'typed-input-conversion': 'Typované DTO: konverzia a validačné obmedzenia', 'input-styles': 'params() a DTO vedľa seba', outputs: 'Výstupy a odpovede', 'pagination-guide': 'Stránkovanie', caching: 'Cachovanie a podmienené požiadavky', testing_guide: 'Testovanie API',
  authorization: 'Autorizácia', 'nette-security': 'Roly a ACL (Nette Security)', 'rate-limit': 'Obmedzenie požiadaviek', idempotency: 'Idempotentné kľúče', cors: 'CORS', logging: 'Logovanie', errors: 'Spracovanie chýb', 'problem-details': 'Problem Details (RFC 9457)', 'di-extension': 'DI rozšírenie', attributes: 'Endpointy z atribútov',
  openapi: 'OpenAPI', 'openapi-export': 'Export OpenAPI a kontrola v CI', 'api-docs-ui': 'Stránka s dokumentáciou API', 'client-generation': 'Generovanie klientov', console: 'Webová konzola', 'tracy-panel': 'Ladenie s Tracy', observability: 'ID požiadavky, metriky a tracing', links: 'Odkazy a verzie', versioning: 'Verzie tejto dokumentácie',
  upgrade: 'Návod na upgrade', 'upgrade-4': 'Upgrade 3.x na 4.0', contributing: 'Prispievanie', overview: 'Prehľad',
  'hello-world': 'Príklad: hello world', 'params-validation': 'Príklad: parametre a validácia', auth: 'Príklad: autorizácia a obmedzenie požiadaviek', 'openapi-console': 'Príklad: OpenAPI a konzola', 'logging-errors': 'Príklad: logovanie a chyby', 'cors-ex': 'Príklad: CORS', 'problem-details-ex': 'Príklad: Problem Details', 'di-extension-ex': 'Príklad: DI rozšírenie', 'attributes-ex': 'Príklad: endpointy z atribútov', 'openapi-snapshot': 'Príklad: snapshot OpenAPI', 'client-generation-ex': 'Príklad: generovanie klientov',
  layers: 'Vrstvy', 'api-decider': 'ApiDecider a endpointy', presenter: 'Spracovanie v ApiPresenteri', middlewares: 'Middlewary (PSR-15)', contributte: 'Integrácia s Contributte', 'psr15-ex': 'Príklad: PSR-15 middlewary', 'nette-security-ex': 'Príklad: roly a ACL z Nette Security', 'tracy-ex': 'Príklad: panel Tracy', 'observability-ex': 'Príklad: ID požiadavky, metriky a tracing',
  'custom-authorization': 'Príklad: vlastná autorizácia', 'json-body': 'Príklad: JSON a surové telo', 'file-upload': 'Príklad: nahrávanie súborov', 'typed-input-ex': 'Príklad: typovaný vstup', pagination: 'Príklad: stránkovanie', etag: 'Príklad: ETag', versions: 'Príklad: verzie API', 'rate-limit-ex': 'Príklad: obmedzenie požiadaviek', 'idempotency-ex': 'Príklad: idempotencia', testing: 'Príklad: testovanie',
  deprecation: 'Zastarávanie endpointov a sunset', 'deprecation-ex': 'Príklad: zastarávanie',
}

function nav(l: Labels, p: string): DefaultTheme.NavItem[] {
  return [
    { text: l.guide, link: `${p}/guide/getting-started`, activeMatch: `^${p}/guide/` },
    { text: l.examples, link: `${p}/examples/`, activeMatch: `^${p}/examples/` },
    { text: l.reference, link: `${p}/api/reference` },
    { text: l.faq, link: `${p}/faq` },
    {
      text: l.version,
      items: [
        { text: l.changelog, link: `${p}/changelog` },
        { text: l.upgrade, link: `${p}/upgrade` },
        { text: l['upgrade-4'], link: `${p}/upgrade-4.0` },
        { text: l.versioning, link: `${p}/guide/versioning` },
      ],
    },
  ]
}

function sidebar(l: Labels, p: string): DefaultTheme.SidebarItem[] {
  const g = (k: string, label = k) => ({ text: l[label], link: `${p}/guide/${k}` })
  const e = (k: string, label = k) => ({ text: l[label], link: `${p}/examples/${k}` })
  return [
    { text: l.start, items: [g('getting-started'), g('di-extension'), g('attributes')] },
    { text: l.basics, items: [g('handlers'), g('params'), g('typed-input'), g('typed-input-body'), g('typed-input-conversion'), g('input-styles'), g('outputs'), g('pagination', 'pagination-guide'), g('caching'), g('errors'), g('problem-details'), g('testing', 'testing_guide')] },
    { text: l.concepts, items: [g('architecture'), g('layers'), g('api-decider'), g('presenter'), g('middlewares'), g('contributte')] },
    { text: l.security, items: [g('authorization'), g('nette-security'), g('rate-limit'), g('idempotency'), g('cors'), g('logging')] },
    { text: l.docs, items: [g('openapi'), g('openapi-export'), g('api-docs-ui'), g('client-generation'), g('console'), g('tracy-panel'), g('observability'), g('links'), g('deprecation')] },
    {
      text: l.examples,
      items: [
        { text: l.overview, link: `${p}/examples/` },
        e('hello-world'), e('params-validation'), e('typed-input', 'typed-input-ex'), e('auth'), e('cors', 'cors-ex'), e('openapi-console'), e('logging-errors'), e('problem-details', 'problem-details-ex'), e('di-extension', 'di-extension-ex'), e('attributes', 'attributes-ex'), e('openapi-snapshot'), e('client-generation', 'client-generation-ex'),
        e('custom-authorization'), e('json-body'), e('file-upload'), e('pagination'), e('etag'), e('versions'), e('rate-limit', 'rate-limit-ex'), e('idempotency', 'idempotency-ex'), e('testing'), e('psr15-middlewares', 'psr15-ex'), e('nette-security-acl', 'nette-security-ex'), e('deprecation', 'deprecation-ex'), e('tracy-panel', 'tracy-ex'), e('observability', 'observability-ex'),
      ],
    },
    {
      text: l.more,
      items: [
        { text: l.reference, link: `${p}/api/reference` },
        { text: l.faq, link: `${p}/faq` },
        { text: l.changelog, link: `${p}/changelog` },
        { text: l.upgrade, link: `${p}/upgrade` },
        { text: l['upgrade-4'], link: `${p}/upgrade-4.0` },
        g('versioning'),
        { text: l.contributing, link: `${p}/contributing` },
      ],
    },
  ]
}

export const navEn = nav(en, '')
export const navSk = nav(sk, '/sk')
export const sidebarEn = sidebar(en, '')
export const sidebarSk = sidebar(sk, '/sk')
