---
title: 'Example: testing'
description: 'Runnable Nette API example with PHPUnit tests that call the endpoint through ApiTester, without a web server: success, params, output schemas, authorization and rate limit.'
---

# Example: testing

An article endpoint and tests that call it through [`ApiTester`](/guide/testing), so the router, the authorization, the rate limit and the params run as in a real request.

<ProjectSource name="testing" :files="['tests/ApiTestCase.php', 'tests/HandlerTest.php', 'tests/ParamsTest.php', 'tests/OutputTest.php', 'tests/AuthorizationTest.php', 'tests/RateLimitTest.php', 'tests/tests.neon', 'config/common.neon', 'app/Api/ArticleDetailHandler.php', 'e2e.sh']" />

<Diagram name="examples-testing-1" alt="A test builds a request, ApiTester turns it into an HTTP request for the router and ApiPresenter, and the answer is a TestResponse with assertions; tests.neon puts in fake tokens, clock and storage" />

| Test | What it checks |
| --- | --- |
| `HandlerTest` | a found and a missing article |
| `ParamsTest` | a missing `id` and one that is not a number are refused |
| `OutputTest` | the response matches its schema and the OpenAPI spec |
| `AuthorizationTest` | no token, a token from another IP, `asUser()` |
| `RateLimitTest` | `429` after the limit and the next window |

## The base test case

`createApi()` returns the container of the application with `tests.neon` added.

<<< @/../examples/testing/tests/ApiTestCase.php

## Fakes

<<< @/../examples/testing/tests/tests.neon{yaml}

## The application

The services a test replaces have names.

<<< @/../examples/testing/config/common.neon{yaml}

## The tested handler

<<< @/../examples/testing/app/Api/ArticleDetailHandler.php

## Responses

<<< @/../examples/testing/tests/HandlerTest.php

## Params

<<< @/../examples/testing/tests/ParamsTest.php

## Outputs

<<< @/../examples/testing/tests/OutputTest.php

## Authorization

<<< @/../examples/testing/tests/AuthorizationTest.php

## Rate limit

<<< @/../examples/testing/tests/RateLimitTest.php

## The test script

<<< @/../examples/testing/e2e.sh{bash}

## FAQ

### Do I need a web server for these tests?

No. `e2e.sh` adds one HTTP request to show that the application also answers over HTTP.

### Why test outputs?

In production outputs are not checked, so a test is the place where a changed response is caught. See [Outputs](/guide/outputs).

### Can I still call `handle()` directly?

Yes. It is a plain method, but then the params, the authorization and the router are not tested.

### Which PHPUnit version?

12 or 13, installed as a dev dependency of the example.
