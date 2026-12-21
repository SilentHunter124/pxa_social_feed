<?php

namespace Pixelant\PxaSocialFeed\Domain\Repository;

/***************************************************************
 *
 *  Copyright notice
 *
 *  (c) 2015
 *
 *  All rights reserved
 *
 *  This script is part of the TYPO3 project. The TYPO3 project is
 *  free software; you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License as published by
 *  the Free Software Foundation; either version 3 of the License, or
 *  (at your option) any later version.
 *
 *  The GNU General Public License can be found at
 *  http://www.gnu.org/copyleft/gpl.html.
 *
 *  This script is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *
 *  This copyright notice MUST APPEAR in all copies of the script!
 ***************************************************************/
use Pixelant\PxaSocialFeed\Domain\Model\FacebookPage;
use Pixelant\PxaSocialFeed\Domain\Model\Token;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Persistence\Generic\QueryResult;
use TYPO3\CMS\Extbase\Persistence\QueryInterface;
use TYPO3\CMS\Extbase\Persistence\QueryResultInterface;

/**
 * The repository for Feeds
 */
class TokenRepository extends AbstractBackendRepository
{
    /**
     * @var array $defaultOrderings
     */
    protected $defaultOrderings = [
        'crdate' => QueryInterface::ORDER_DESCENDING,
    ];

    /**
     * Finds a facebook page token based on the parent token (user token) and the social id.
     *
     * @param Token  $token
     * @param string $fbSocialId
     *
     * @return QueryResultInterface<QueryResult>
     */
    public function findFacebookPageToken(Token $token, string $fbSocialId)
    {
        $query = $this->createQuery();
        $query->getQuerySettings()->setIgnoreEnableFields(true);
        $query->matching(
            $query->logicalAnd(
                $query->equals('parentToken', $token),
                $query->equals('fbSocialId', $fbSocialId),
            )
        );

        $query->setLimit(1);

        return $query->execute();
    }

    /**
     * @param array<string, int|string> $pageToken
     */
    public function addPageToken(array $pageToken): void
    {
        $pageAccessToken = [
            'tstamp' => time(),
            'crdate' => time(),
            'type' => Token::FACEBOOK_PAGE,
        ] + $pageToken;

        GeneralUtility::makeInstance(ConnectionPool::class)
            ->getConnectionForTable('tx_pxasocialfeed_domain_model_token')
            ->insert('tx_pxasocialfeed_domain_model_token', $pageAccessToken)
        ;
    }

    /**
     * @param FacebookPage[] $pages
     */
    public function renewFacebookTokens(int $uid, string $accessToken, array $pages): void
    {
        $table = 'tx_pxasocialfeed_domain_model_token';
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable($table);
        $connection->transactional(function () use ($connection, $table, $uid, $accessToken, $pages): void {
            $parent = ['uid' => $uid, 'deleted' => 0, 'parent_token' => 0];
            $connection->update($table, ['access_token' => $accessToken, 'tstamp' => time()], $parent);
            $app = $connection->select(['app_id', 'app_secret'], $table, $parent)->fetchAssociative();
            if (!$app) {
                throw new \RuntimeException('Missing parent token.');
            }

            // The provider may return a partial list. Never delete unlisted page records.
            foreach ($pages as $page) {
                if ($page->getId() === '' || $page->getAccessToken() === '') {
                    throw new \UnexpectedValueException('Incomplete page token.');
                }
                $key = [
                    'parent_token' => $uid,
                    'fb_social_id' => $page->getId(),
                    'type' => Token::FACEBOOK_PAGE,
                    'deleted' => 0,
                ];
                $values = $app + ['name' => $page->getName(), 'access_token' => $page->getAccessToken()];
                // Include hidden pages while keeping the explicit deleted constraint.
                $query = $connection->createQueryBuilder();
                $query->getRestrictions()->removeAll();
                $query->select('uid')->from($table);
                foreach ($key as $column => $value) {
                    $query->andWhere($query->expr()->eq($column, $query->createNamedParameter($value)));
                }
                if ($query->executeQuery()->fetchOne() !== false) {
                    $connection->update($table, $values + ['tstamp' => time()], $key);
                } else {
                    $this->addPageToken($key + $values + ['hidden' => 0]);
                }
            }
        });
    }

    /**
     * @param int $tokenUid
     */
    public function removeAllPageTokensByParentToken(int $tokenUid): void
    {
        GeneralUtility::makeInstance(ConnectionPool::class)
            ->getConnectionForTable('tx_pxasocialfeed_domain_model_token')
            ->delete('tx_pxasocialfeed_domain_model_token', [
                'parent_token' => $tokenUid,
            ])
        ;
    }

    /**
     * @param int    $uid
     * @param string $accessToken
     */
    public function updateAccessToken(int $uid, string $accessToken): void
    {
        GeneralUtility::makeInstance(ConnectionPool::class)
            ->getConnectionForTable('tx_pxasocialfeed_domain_model_token')
            ->update(
                'tx_pxasocialfeed_domain_model_token',
                ['access_token' => (string)$accessToken],
                ['uid' => $uid],
                ['access_token' => \TYPO3\CMS\Core\Database\Connection::PARAM_STR]
            )
        ;
    }
}
