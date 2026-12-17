# Roles and ACL of Nette Security

Endpoints that let in the roles and the permissions the application already has in Nette Security: `#[Authorize(role: 'admin')]`, `#[Authorize(resource: 'article', privilege: 'edit')]`, two attributes on one handler, and the `authorize` key in neon. A bearer token becomes a `Nette\Security\IIdentity`. Nobody signed in answers 401, the wrong one answers 403.

Documentation: [tomaj.github.io/nette-api/examples/nette-security-acl](https://tomaj.github.io/nette-api/examples/nette-security-acl)

Needs nette-api 4.0 and `nette/security`.

| Token | User | Roles |
| --- | --- | --- |
| `reader-token` | Rudo | reader |
| `editor-token` | Emil | editor |
| `chief-token` | Clara | editor, chief |
| `admin-token` | Anna | admin |
| `printer-token` | nobody, a machine | |

## Run it

```bash
composer install
php -S 127.0.0.1:8000 -t public public/index.php
curl -i -H 'Authorization: Bearer admin-token' http://127.0.0.1:8000/api/v1/reports
curl -i -H 'Authorization: Bearer editor-token' http://127.0.0.1:8000/api/v1/reports
curl -i http://127.0.0.1:8000/api/v1/reports
curl -H 'Authorization: Bearer chief-token' http://127.0.0.1:8000/api/v1/me
```

The first call answers 200, the second 403 and the third 401. With `-H 'Accept: application/problem+json'` the 403 and the 401 come as problem details.

## Test it

```bash
./e2e.sh
```

`e2e.sh` starts the PHP built-in server on port 8103 and checks every response with curl. CI runs it against the current code of the library with `examples/ci/example.sh nette-security-acl`.
