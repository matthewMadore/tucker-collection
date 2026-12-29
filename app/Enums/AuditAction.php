<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * An admin change or account event recorded in the audit trail
 * (audit_entries).
 */
enum AuditAction: string
{
    case PieceAdded = 'piece_added';
    case PieceEdited = 'piece_edited';
    case PieceDeleted = 'piece_deleted';
    case StatusChanged = 'status_changed';
    case Ranked = 'ranked';
    case Unranked = 'unranked';
    case Reordered = 'reordered';
    case PhotosAdded = 'photos_added';
    case PhotoReplaced = 'photo_replaced';
    case PhotoRotated = 'photo_rotated';
    case PhotoRemoved = 'photo_removed';
    case OrderShipped = 'order_shipped';
    case OrderRefunded = 'order_refunded';
    case PageEdited = 'page_edited';
    case FaqAdded = 'faq_added';
    case FaqEdited = 'faq_edited';
    case FaqDeleted = 'faq_deleted';
    case LoggedIn = 'logged_in';
    case LoggedOut = 'logged_out';
    case ProfileUpdated = 'profile_updated';
    case PasswordChanged = 'password_changed';
    case PasswordReset = 'password_reset';
    case TwoFactorEnabled = 'two_factor_enabled';
    case TwoFactorDisabled = 'two_factor_disabled';
    /** No longer recorded (deleting an account from the site was removed); kept so older Activity entries still read. */
    case AccountDeleted = 'account_deleted';

    /**
     * What happened, as the Activity page says it ("Pat edited Owl").
     */
    public function label(): string
    {
        return match ($this) {
            self::PieceAdded => __('added'),
            self::PieceEdited => __('edited'),
            self::PieceDeleted => __('deleted'),
            self::StatusChanged => __('changed the status of'),
            self::Ranked => __('ranked'),
            self::Unranked => __('unranked'),
            self::Reordered => __('moved'),
            self::PhotosAdded => __('added photos to'),
            self::PhotoReplaced => __('replaced a photo of'),
            self::PhotoRotated => __('rotated a photo of'),
            self::PhotoRemoved => __('removed a photo of'),
            self::OrderShipped => __('shipped'),
            self::OrderRefunded => __('refunded'),
            self::PageEdited => __('edited'),
            self::FaqAdded => __('added'),
            self::FaqEdited => __('edited'),
            self::FaqDeleted => __('deleted'),
            self::LoggedIn => __('logged in'),
            self::LoggedOut => __('logged out'),
            self::ProfileUpdated => __('updated their profile'),
            self::PasswordChanged => __('changed their password'),
            self::PasswordReset => __('reset their password'),
            self::TwoFactorEnabled => __('turned on two-factor login'),
            self::TwoFactorDisabled => __('turned off two-factor login'),
            self::AccountDeleted => __('deleted their account'),
        };
    }
}
