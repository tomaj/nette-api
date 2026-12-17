<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Component;

use Nette\Application\UI\Form;
use Nette\Http\Request;
use Nette\Http\UrlScript;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Attribute\Authorize;
use Tomaj\NetteApi\Authorization\AclAuthorization;
use Tomaj\NetteApi\Authorization\BearerTokenAuthorization;
use Tomaj\NetteApi\Authorization\HeaderApiKeyAuthentication;
use Tomaj\NetteApi\Component\ApiConsoleControl;
use Tomaj\NetteApi\EndpointIdentifier;
use Tomaj\NetteApi\Handlers\EchoHandler;
use Tomaj\NetteApi\Misc\StaticIpDetector;
use Tomaj\NetteApi\Misc\StaticTokenRepository;

final class ApiConsoleControlTest extends TestCase
{
    /**
     * Issue 208: the console asks for the token or the API key of an endpoint also when role and ACL rules stand in front of it
     */
    public function testTheFormAsksForTheCredentialsOfAnEndpointWithRules(): void
    {
        $tokens = new StaticTokenRepository();
        $ip = new StaticIpDetector('127.0.0.1');
        $rules = [new Authorize(role: 'editor')];

        $bearer = $this->form(new AclAuthorization(new BearerTokenAuthorization($tokens, $ip), $rules));
        $this->assertSame('Token', $bearer['token']->getCaption());

        $header = $this->form(new AclAuthorization(new HeaderApiKeyAuthentication('X-Newsroom-Key', $tokens, $ip), $rules));
        $this->assertSame('API key', $header['header_api_key']->getCaption());
        $this->assertNull($header->getComponent('token', false), 'a key in a header is no bearer token');
    }

    private function form(AclAuthorization $authorization): Form
    {
        $control = new ApiConsoleControl(
            new Request(new UrlScript('http://newsroom.test/')),
            new EndpointIdentifier('POST', '1', 'articles', 'publish'),
            new EchoHandler(),
            $authorization,
        );

        $form = $control['consoleForm'];
        $this->assertInstanceOf(Form::class, $form);

        return $form;
    }
}
