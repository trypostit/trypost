<?php

declare(strict_types=1);

namespace App\Enums\Inbox;

enum ScoreLevel: string
{
    case GettingStarted = 'getting_started';
    case FindingYourVoice = 'finding_your_voice';
    case ReplyingRegularly = 'replying_regularly';
    case ConversingConsistently = 'conversing_consistently';
    case CommunityChampion = 'community_champion';

    private const int GETTING_STARTED_UP_TO = 20;

    private const int FINDING_YOUR_VOICE_UP_TO = 40;

    private const int REPLYING_REGULARLY_UP_TO = 60;

    private const int CONVERSING_CONSISTENTLY_UP_TO = 80;

    public static function fromScore(int $score): self
    {
        return match (true) {
            $score <= self::GETTING_STARTED_UP_TO => self::GettingStarted,
            $score <= self::FINDING_YOUR_VOICE_UP_TO => self::FindingYourVoice,
            $score <= self::REPLYING_REGULARLY_UP_TO => self::ReplyingRegularly,
            $score <= self::CONVERSING_CONSISTENTLY_UP_TO => self::ConversingConsistently,
            default => self::CommunityChampion,
        };
    }
}
