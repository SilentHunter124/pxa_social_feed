<?php

declare(strict_types=1);

namespace Pixelant\PxaSocialFeed\Controller;

use League\OAuth2\Client\Provider\Exception\IdentityProviderException;
use League\OAuth2\Client\Token\AccessToken;
use Pixelant\PxaSocialFeed\Domain\Repository\TokenRepository;
use Pixelant\PxaSocialFeed\Exception\FacebookObtainAccessTokenException;
use Pixelant\PxaSocialFeed\Feed\Source\FacebookSource;
use Pixelant\PxaSocialFeed\Provider\Facebook;
use Pixelant\PxaSocialFeed\Utility\OAuthCallbackUriBuilder;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\HtmlResponse;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\PathUtility;

/**
 * Class EidController
 */
class EidController
{
    public const IDENTIFIER = 'pxa_social_feed_fb_access_token';

    /**
     * @var TokenRepository
     */
    private $tokenRepository;

    public function __construct()
    {
        $this->tokenRepository = GeneralUtility::makeInstance(TokenRepository::class);
    }

    /**
     * Add access token
     *
     * @param ServerRequestInterface $request
     * @return ResponseInterface
     */
    public function addFbAccessTokenAction(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        if (!is_string($query['code'] ?? null) || $query['code'] === '') {
            return new HtmlResponse('Missing authorization code.', 400);
        }
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        $tokenUid = $this->consumeState($query);
        if ($tokenUid === null) {
            return new HtmlResponse('Invalid or expired OAuth state. Start token generation again in the backend.', 400);
        }
        return $this->processRequest($request, new HtmlResponse(''), $tokenUid);
    }

    protected function consumeState(array $query): ?int
    {
        $state = $query['state'] ?? null;
        $pending = $_SESSION['pxa_social_feed_oauth'] ?? [];
        if (isset($query['token']) || !is_string($state) || $state === '' || !is_array($pending)) {
            return null;
        }
        foreach ($pending as $uid => $expected) {
            if (is_int($uid) && $uid > 0 && is_string($expected) && hash_equals($expected, $state)) {
                unset($_SESSION['pxa_social_feed_oauth'][$uid]);
                return $uid;
            }
        }
        return null;
    }

    protected function processRequest(ServerRequestInterface $request, ResponseInterface $response, int $tokenUid): ResponseInterface
    {
        $credentials = $this->getTokenAppIdAndSecret($tokenUid);
        $appId = $credentials['app_id'] ?? '';
        $appSecret = $credentials['app_secret'] ?? '';
        if (!$appId || !$appSecret) {
            return new HtmlResponse('Missing app ID and secret.', 400);
        }
        try {
            $fb = new Facebook([
                'clientId' => $appId,
                'clientSecret' => $appSecret,
                'redirectUri' => $this->buildRedirectUrl($tokenUid, $request),
                'graphApiVersion' => FacebookSource::GRAPH_VERSION,
            ]);
            $accessToken = $this->obtainAccessToken($fb, $request->getQueryParams()['code']);
            $this->getAndPersistLongLivedAccessToken($fb, $accessToken, $tokenUid, $response);
        } catch (FacebookObtainAccessTokenException $exception) {
            return new HtmlResponse(htmlspecialchars($exception->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), $exception->getStatusCode());
        } catch (\Exception $exception) {
            return new HtmlResponse('Token generation failed. Check the provider credentials and permissions.', 503);
        }
        return $response->withHeader('Cache-Control', 'no-store')->withHeader('Referrer-Policy', 'no-referrer');
    }

    /**
     * Convert access token to long live token
     *
     * @param Facebook $fb
     * @param AccessToken $accessToken
     * @param int $tokenUid
     * @param ResponseInterface $response
     */
    protected function getAndPersistLongLivedAccessToken(
        Facebook $fb,
        AccessToken $accessToken,
        int $tokenUid,
        ResponseInterface $response
    ): void {
        // Exchanges a short-lived access token for a long-lived one
        try {
            $accessToken = $fb->getLongLivedAccessToken($accessToken->getToken());
        } catch (\Exception $e) {
            $accessTokenException = new FacebookObtainAccessTokenException(
                'Error getting long-lived access token: ' . $e->getMessage(),
                1562674067812
            );
            $accessTokenException->setStatusCode(503);

            throw $accessTokenException;
        }

        $pages = $fb->getLongLivePageTokens('me', $accessToken);
        $this->tokenRepository->renewFacebookTokens($tokenUid, (string)$accessToken, $pages);

        $asset = 'EXT:pxa_social_feed/Resources/Public/JavaScript/oauth-complete.js';
        $script = method_exists(PathUtility::class, 'getSystemResourceUri')
            ? (string)PathUtility::getSystemResourceUri($asset)
            : PathUtility::getPublicResourceWebPath($asset);
        $content = '<p>Token saved. If this window stays open, close it and refresh the token list in TYPO3.</p>';
        $content .= '<script src="' . htmlspecialchars($script, ENT_QUOTES, 'UTF-8') . '" data-token-uid="' . $tokenUid . '"></script>';
        $response->getBody()->write($content);
    }

    /**
     * Get app id and secret by token uid
     *
     * @param int $tokenUid
     * @return array
     */
    protected function getTokenAppIdAndSecret(int $tokenUid): array
    {
        $row = GeneralUtility::makeInstance(ConnectionPool::class)
            ->getConnectionForTable('tx_pxasocialfeed_domain_model_token')
            ->select(
                ['app_id', 'app_secret'],
                'tx_pxasocialfeed_domain_model_token',
                [
                    'uid' => $tokenUid,
                ]
            )
            ->fetchAssociative();

        if (is_array($row)) {
            return $row;
        }

        return [];
    }

    /**
     * Get user access token
     *
     * @param Facebook $fb
     * @return AccessToken
     * @throws FacebookObtainAccessTokenException
     */
    protected function obtainAccessToken(Facebook $fb, string $code): AccessToken
    {
        try {
            $accessToken = $fb->getAccessToken('authorization_code', [
                'code' => $code,
            ]);
        } catch (IdentityProviderException $e) {
            // When Graph returns an error
            $accessTokenException = new FacebookObtainAccessTokenException(
                'Graph returned an error: ' . $e->getMessage(),
                1562673299941
            );
            $accessTokenException->setStatusCode(503);
            throw $accessTokenException;
        } catch (\Exception $e) {
            // When validation fails or other local issues
            $accessTokenException = new FacebookObtainAccessTokenException(
                'Facebook SDK returned an error: ' . $e->getMessage(),
                1562673334457
            );
            $accessTokenException->setStatusCode(503);
            throw $accessTokenException;
        }

        if (!isset($accessToken)) {
            $accessTokenException = new FacebookObtainAccessTokenException(
                'Bad request',
                1562673399351
            );
            $accessTokenException->setStatusCode(400);
            throw $accessTokenException;
        }

        return $accessToken;
    }

    /**
     * Redirect url
     *
     * @param int $tokenUid
     * @return string
     */
    protected function buildRedirectUrl(int $tokenUid, ?ServerRequestInterface $request = null): string
    {
        return OAuthCallbackUriBuilder::build($tokenUid, $request);
    }
}
