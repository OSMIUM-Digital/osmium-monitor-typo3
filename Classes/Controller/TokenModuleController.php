<?php

declare(strict_types=1);

namespace OsmiumDigital\Monitor\Controller;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use OsmiumDigital\Monitor\Service\TokenProvider;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;

/**
 * Backend module "Admin Tools → Osmium Digital Monitor": stores the Domain-Tool token in the database, so deployments that
 * overwrite config/system/settings.php do not remove it.
 */
final class TokenModuleController
{
    public const MODULE_IDENTIFIER = 'tools_osmiumdigitalmonitor';

    public function __construct(
        private readonly ModuleTemplateFactory $moduleTemplateFactory,
        private readonly TokenProvider $tokenProvider,
        private readonly UriBuilder $uriBuilder,
    ) {}

    public function handleRequest(ServerRequestInterface $request): ResponseInterface
    {
        if ($request->getMethod() === 'POST') {
            return $this->save($request);
        }

        $view = $this->moduleTemplateFactory->create($request);
        $view->setTitle('Osmium Digital Monitor');
        $view->assignMultiple([
            'source' => $this->tokenProvider->getSource(),
            'maskedToken' => $this->mask($this->tokenProvider->getToken()),
            'environmentVariable' => TokenProvider::ENVIRONMENT_VARIABLE,
            'actionUri' => (string)$this->uriBuilder->buildUriFromRoute(self::MODULE_IDENTIFIER),
        ]);

        return $view->renderResponse('TokenModule');
    }

    private function save(ServerRequestInterface $request): ResponseInterface
    {
        $body = (array)$request->getParsedBody();
        $view = $this->moduleTemplateFactory->create($request);

        if (isset($body['remove'])) {
            $this->tokenProvider->removeStoredToken();
            $view->addFlashMessage('Der Token wurde aus der Datenbank entfernt.', 'Token entfernt');
        } else {
            $token = trim((string)($body['agentToken'] ?? ''));
            if (TokenProvider::isValid($token)) {
                $this->tokenProvider->storeToken($token);
                $view->addFlashMessage('Im Domain-Tool jetzt „Jetzt abrufen“ klicken.', 'Token gespeichert');
            } else {
                $view->addFlashMessage('Der Token besteht aus 32 bis 128 Buchstaben und Ziffern.', 'Token ungültig', ContextualFeedbackSeverity::ERROR);
            }
        }

        return new RedirectResponse((string)$this->uriBuilder->buildUriFromRoute(self::MODULE_IDENTIFIER));
    }

    private function mask(string $token): string
    {
        if ($token === '') {
            return '';
        }

        return substr($token, 0, 4) . str_repeat('•', 8) . substr($token, -4);
    }
}
