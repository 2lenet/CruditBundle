<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\Client;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

/**
 * Application de démonstration : tout est autorisé (rôles de Crudit compris), sauf le rôle NOBODY, qui sert à tester
 * ce que l'utilisateur n'a pas le droit de voir (menu), et la transition « archive » du workflow des interventions
 * (lot 3.4.c). L'authentification (http_basic) ne sert qu'au menu utilisateur. Lot 3.3.g : la modification d'un client
 * inactif par sa fiche modifiable (RECORD_EDIT), pour la fiche lue avec le motif. La création par la fiche modifiable est
 * refusée à bob (RECORD_NEW) : « Enregistrer et créer » de la modification ne lui est pas proposé.
 */
class AllowAllVoter implements VoterInterface
{
    public const NOBODY = 'ROLE_NOBODY';
    public const ARCHIVE = 'ROLE_INTERVENTION_WF_ARCHIVE';
    public const RECORD_EDIT = 'ROLE_CLIENTRECORD_EDIT';
    public const RECORD_NEW = 'ROLE_CLIENTRECORD_NEW';

    public function vote(TokenInterface $token, mixed $subject, array $attributes, ?Vote $vote = null): int
    {
        if (\in_array(self::RECORD_EDIT, $attributes, true) && $subject instanceof Client && !$subject->isActive()) {
            return self::ACCESS_DENIED;
        }

        if (\in_array(self::RECORD_NEW, $attributes, true) && $token->getUserIdentifier() === 'bob') {
            return self::ACCESS_DENIED;
        }

        return \in_array(self::NOBODY, $attributes, true) || \in_array(self::ARCHIVE, $attributes, true)
            ? self::ACCESS_DENIED
            : self::ACCESS_GRANTED;
    }
}
