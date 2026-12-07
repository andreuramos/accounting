<?php

namespace App\Infrastructure\Repository;

use App\Domain\Entities\User;
use App\Domain\Exception\UserNotFoundException;
use App\Domain\Repository\UserRepositoryInterface;
use App\Domain\ValueObject\AuthToken;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Id;
use PDO;

class MysqlUserRepository implements UserRepositoryInterface
{
    public function __construct(private readonly PDO $PDO)
    {
    }

    public function save(User $user): void
    {
        $email = $user->email()->toString();
        $password = $user->passwordHash();
        $refreshToken = (string) $user->refreshToken();
        $accountId = $this->getAccountId($user);

        if (null === $user->id()->getInt()) {
            $stmt = $this->PDO->prepare(
                "INSERT INTO user (email, password, refresh_token, account_id) " .
                "VALUES (:email, :password, :refresh_token, :account_id)"
            );
        } else {
            $userId = $user->id()->getInt();
            $stmt = $this->PDO->prepare(
                "UPDATE user SET " .
                "email = :email, password = :password, refresh_token = :refresh_token, account_id = :account_id " .
                "WHERE id = :id"
            );
            $stmt->bindParam(':id', $userId);
        }
        $stmt->bindParam(':email', $email);
        $stmt->bindParam(':password', $password);
        $stmt->bindParam(':refresh_token', $refreshToken);
        $stmt->bindParam(':account_id', $accountId);

        $stmt->execute();
    }

    public function getByEmail(Email $email): ?User
    {
        $emailStr = $email->toString();
        $stmt = $this->PDO->prepare(
            "SELECT user.* FROM user WHERE email = :email;"
        );
        $stmt->bindParam(':email', $emailStr);
        $stmt->execute();
        $result = $stmt->fetch();

        if (empty($result)) {
            return null;
        }

        $user = new User(
            new Id($result['id']),
            new Email($result['email']),
            $result['password']
        );
        $token = new AuthToken($result['refresh_token']);
        $user->setRefreshToken($token);
        $user->setAccountId(new Id($result['account_id']));

        return $user;
    }

    public function getByEmailOrFail(Email $email): User
    {
        $user = $this->getByEmail($email);

        if (null === $user) {
            throw new UserNotFoundException('email', $email->toString());
        }

        return $user;
    }

    public function linkTaxIdentityToUser(Id $userId, string $taxNumber): void
    {
        $taxIdentityStmt = $this->PDO->prepare(
            'SELECT id FROM tax_identity WHERE tax_number = :taxNumber'
        );
        $taxIdentityStmt->bindParam('taxNumber', $taxNumber);
        $taxIdentityStmt->execute();
        $taxIdentity = $taxIdentityStmt->fetch();

        $stmt = $this->PDO->prepare(
            'UPDATE user SET tax_identity_id = :taxIdentityId ' .
            'WHERE id = :userID'
        );
        $userIdInt = $userId->getInt();
        $stmt->bindParam('userID', $userIdInt);
        $stmt->bindParam('taxIdentityId', $taxIdentity['id']);
        $stmt->execute();
    }

    private function getAccountId(User $user): int|null
    {
        return $user->accountId()?->getInt();
    }
}
