<?php

declare(strict_types=1);

namespace App\Enums\GoogleBusiness;

use App\Enums\Inbox\ReviewRejectionReason;

/**
 * @see https://developers.google.com/my-business/reference/rest/v4/accounts.locations.reviews#policyviolation
 */
enum PolicyViolation: string
{
    case Unspecified = 'POLICY_VIOLATION_UNSPECIFIED';
    case AccountRestrictedAndSuspended = 'ACCOUNT_RESTRICTED_AND_SUSPENDED';
    case AccountRestrictedAndEditRejected = 'ACCOUNT_RESTRICTED_AND_EDIT_REJECTED';
    case AssociatedAccountSuspended = 'ASSOCIATED_ACCOUNT_SUSPENDED';
    case BusinessIneligible = 'BUSINESS_INELIGIBLE';
    case OwnershipRevoked = 'OWNERSHIP_REVOKED';
    case LocationSuspended = 'LOCATION_SUSPENDED';
    case LocationDisabled = 'LOCATION_DISABLED';
    case LocationVerificationRequired = 'LOCATION_VERIFICATION_REQUIRED';
    case PoBox = 'PO_BOX';
    case GooglePaySuspension = 'GOOGLE_PAY_SUSPENSION';
    case EditingRestriction = 'EDITING_RESTRICTION';
    case IllegalBusinessHoursEdit = 'ILLEGAL_BUSINESS_HOURS_EDIT';
    case FakeEngagement = 'FAKE_ENGAGEMENT';
    case AdultThemed = 'ADULT_THEMED';
    case SexuallyExplicit = 'SEXUALLY_EXPLICIT';
    case AdvertisingAndSolicitation = 'ADVERTISING_AND_SOLICITATION';
    case Dangerous = 'DANGEROUS';
    case GibberishAndRepetitive = 'GIBBERISH_AND_REPETITIVE';
    case Repetitive = 'REPETITIVE';
    case Unclear = 'UNCLEAR';
    case Illegal = 'ILLEGAL';
    case OffTopic = 'OFF_TOPIC';
    case Offensive = 'OFFENSIVE';
    case ViolenceAndGore = 'VIOLENCE_AND_GORE';
    case ChildSafety = 'CHILD_SAFETY';
    case Harassment = 'HARASSMENT';
    case HateSpeech = 'HATE_SPEECH';
    case Impersonation = 'IMPERSONATION';
    case Misinformation = 'MISINFORMATION';
    case Misrepresentation = 'MISREPRESENTATION';
    case ObscenityAndProfanity = 'OBSCENITY_AND_PROFANITY';
    case PersonalInfo = 'PERSONAL_INFO';
    case RegulatedGoodsAndServices = 'REGULATED_GOODS_AND_SERVICES';
    case GenericVandalism = 'GENERIC_VANDALISM';
    case GenericFraud = 'GENERIC_FRAUD';
    case PhotosAndVideosCriteria = 'PHOTOS_AND_VIDEOS_CRITERIA';
    case ModerationError = 'MODERATION_ERROR';
    case Privacy = 'PRIVACY';
    case GenericViolation = 'GENERIC_VIOLATION';
    case GenericQuality = 'GENERIC_QUALITY';
    case IdentityChange = 'IDENTITY_CHANGE';
    case GeographicLocationChange = 'GEOGRAPHIC_LOCATION_CHANGE';

    /**
     * Google may add values, so a missing or unknown one reads as unspecified.
     */
    public static function fromApi(?string $value): self
    {
        return self::tryFrom((string) $value) ?? self::Unspecified;
    }

    public function rejectionReason(): ReviewRejectionReason
    {
        return match ($this) {
            self::Unspecified, self::FakeEngagement, self::PhotosAndVideosCriteria, self::GenericViolation => ReviewRejectionReason::Policy,
            self::AccountRestrictedAndSuspended, self::AccountRestrictedAndEditRejected, self::AssociatedAccountSuspended, self::BusinessIneligible, self::LocationSuspended, self::LocationDisabled, self::PoBox, self::GooglePaySuspension, self::EditingRestriction, self::IllegalBusinessHoursEdit, self::IdentityChange, self::GeographicLocationChange => ReviewRejectionReason::ProfileRestricted,
            self::OwnershipRevoked => ReviewRejectionReason::OwnershipRevoked,
            self::LocationVerificationRequired => ReviewRejectionReason::ProfileNotVerified,
            self::AdultThemed, self::SexuallyExplicit, self::Offensive, self::ViolenceAndGore, self::Harassment, self::HateSpeech, self::ObscenityAndProfanity => ReviewRejectionReason::Offensive,
            self::AdvertisingAndSolicitation => ReviewRejectionReason::Promotional,
            self::Dangerous, self::Illegal, self::ChildSafety, self::RegulatedGoodsAndServices => ReviewRejectionReason::Unsafe,
            self::GibberishAndRepetitive, self::Repetitive, self::Unclear, self::OffTopic, self::GenericVandalism, self::GenericQuality => ReviewRejectionReason::Spam,
            self::Impersonation, self::Misinformation, self::Misrepresentation, self::GenericFraud => ReviewRejectionReason::Misleading,
            self::PersonalInfo, self::Privacy => ReviewRejectionReason::PersonalInfo,
            self::ModerationError => ReviewRejectionReason::ModerationError,
        };
    }
}
