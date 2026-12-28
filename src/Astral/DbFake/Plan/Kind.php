<?php

declare(strict_types=1);

namespace Astral\DbFake\Plan;

/** Ce qui sera écrit dans une colonne ; la valeur est le libellé affiché par « inspect ». */
enum Kind: string
{
    case Skip = 'laissée à la base';
    case Null = 'NULL';
    case Name = 'nom inventé';
    case Email = 'e-mail en .test';
    case Password = 'mot de passe de test';
    case Role = 'rôle, dont un administrateur';
    case Reference = 'relation';
    case Date = 'date de l\'année écoulée';
    case Slug = 'identifiant d\'URL';
    case Title = 'titre inventé';
    case Text = 'texte inventé';
    case Paragraph = 'paragraphe inventé';
    case External = 'identifiant externe factice';
    case Integer = 'nombre entier';
    case Amount = 'montant en centimes';
    case Quantity = 'quantité';
    case Decimal = 'nombre décimal';
    case Boolean = 'vrai ou faux';
    case Street = 'rue inventée';
    case Postal = 'code postal factice';
    case City = 'ville inventée';
    case Fixed = 'valeur fixée par la recette';
    case Choice = 'valeurs de la recette';

    /** @return list<self> Générateurs qu'une recette peut demander par « kind ». */
    public static function selectable(): array
    {
        return [self::Name, self::Email, self::Date, self::Slug, self::Title, self::Text, self::Paragraph, self::Integer,
            self::Amount, self::Quantity, self::Decimal, self::Boolean, self::Street, self::Postal, self::City];
    }
}
