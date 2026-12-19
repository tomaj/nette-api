<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Tracy;

use Latte\Engine;
use Psr\Http\Message\ServerRequestInterface;
use Tomaj\NetteApi\Authorization\ApiAuthorizationInterface;
use Tomaj\NetteApi\Logger\LogMasking;
use Tomaj\NetteApi\Trace\RequestTrace;
use Tracy\Debugger;
use Tracy\IBarPanel;

/**
 * The Tracy Bar panel of the last API request, also added to the bluescreen. It needs tracy/tracy and collects nothing
 * unless Tracy is enabled in debug mode with its Bar.
 *
 * JSON responses have no Bar of their own: the panel appears in the Bar of the page that calls the API by AJAX, or of the
 * page a redirect leads to.
 */
final class ApiPanel implements IBarPanel
{
    private ?TraceReport $report = null;

    private bool $registered = false;

    /**
     * @param int $bodyPreview bytes of a request or response body shown, 0 shows none
     */
    public function __construct(private readonly int $bodyPreview = TraceReport::DEFAULT_BODY_PREVIEW)
    {
    }

    /**
     * A new trace for the request, or null while the panel is off
     *
     * @param \Closure(): list<ApiAuthorizationInterface> $authorizations those of the endpoints, their key names are masked too
     */
    public function start(ServerRequestInterface $request, LogMasking $masking, \Closure $authorizations): ?RequestTrace
    {
        if (!Debugger::isEnabled() || Debugger::$productionMode !== false || !Debugger::$showBar) {
            return null;
        }

        $trace = new RequestTrace($request);
        $this->report = new TraceReport($trace, $masking, $authorizations, $this->bodyPreview);
        if (!$this->registered) {
            $this->registered = true;
            Debugger::getBar()->addPanel($this, self::class);
            Debugger::getBlueScreen()->addPanel($this->blueScreenPanel(...));
        }

        return $trace;
    }

    #[\Override]
    public function getTab(): string
    {
        return $this->report === null ? '' : $this->render('tab', ['label' => $this->report->label()]);
    }

    #[\Override]
    public function getPanel(): string
    {
        return $this->report === null ? '' : $this->render('panel', ['label' => $this->report->label(), 'sections' => $this->report->sections()]);
    }

    /**
     * The section under the exception on the bluescreen; Tracy calls it with null once for those
     *
     * @return array{tab: string, panel: string}|null
     */
    private function blueScreenPanel(?\Throwable $exception): ?array
    {
        if ($exception !== null || $this->report === null) {
            return null;
        }

        return ['tab' => 'API request', 'panel' => $this->render('sections', ['sections' => $this->report->sections()])];
    }

    /**
     * @param array<string, mixed> $params
     */
    private function render(string $block, array $params): string
    {
        $latte = new Engine();
        return $latte->renderToString(__DIR__ . '/apiPanel.latte', $params, $block);
    }
}
