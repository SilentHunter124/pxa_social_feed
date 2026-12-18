<?php

declare(strict_types=1);

namespace Pixelant\PxaSocialFeed\Utility;

use Pixelant\PxaSocialFeed\Controller\EidController;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequestFactory;

final class OAuthCallbackUriBuilder
{
    public static function build(int $tokenUid, ?ServerRequestInterface $request = null): string
    {
        $request ??= $GLOBALS['TYPO3_REQUEST'] ?? ServerRequestFactory::fromGlobals();
        $normalizedParams = $request->getAttribute('normalizedParams');
        if (!$normalizedParams instanceof NormalizedParams) {
            $normalizedParams = NormalizedParams::createFromRequest($request);
        }

        return rtrim($normalizedParams->getSiteUrl(), '/') . '/?' . http_build_query([
            'eID' => EidController::IDENTIFIER,
            'token' => $tokenUid,
        ]);
    }
}
