<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Controller;
use App\Models\OrderItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Response;

class CompetitionController extends Controller
{
    public function getAllUserCompetition(Request $request)
    {
        $competitions = OrderItem::query()->competition()->where('user_id', $request->user_id)->verified()->pluck('item_id')->toArray();
        $enrolledCompetitions = [];
        foreach ($competitions as $competition) {
            $competitionDetail = $this->getCompetitionDetail($competition);
            $userCompetitionDetail = $this->getUserCompetitionDetail($competitionDetail['competition_id'], $request->user_id);
            $enrolledCompetitions[] = array_merge($competitionDetail, $userCompetitionDetail);
        }

        return Response::json([
            'data' => $enrolledCompetitions
        ]);
    }

    private function getCompetitionDetail($competition): array
    {
        $competitionDetailRequest = Http::acceptJson()->baseUrl(config('services.ContentContainer.domain'))->get('Admin/competitions/' . $competition);
        $fakeParticipants = $competitionDetailRequest['data']['fake_participants'];
        $realParticipants = OrderItem::query()->verified()->competition()->where('item_id', $competition)->count();
        return [
            'title' => $competitionDetailRequest['data']['title'],
            'gallery' => $competitionDetailRequest['data']['thumbnailGallery'],
            'competition_id' => $competitionDetailRequest['data']['competition_id'],
            'registeredCount' => ($fakeParticipants + $realParticipants),
            'question_count' => $competitionDetailRequest['data']['question_count'],
            'competition_expired' => $competitionDetailRequest['data']['expired_at'] < now()->toDateTimeString(),
            'competition_type' => $competitionDetailRequest['data']['type']
        ];
    }

    private function getUserCompetitionDetail($competitionId, $user_id)
    {
        $getUserCompetitionRequest = Http::acceptJson()->baseUrl(config('services.UserContainer.domain'))->post('getUserCompetition', [
            'user_id' => $user_id,
            'competition_id' => $competitionId
        ]);
        Log::error($getUserCompetitionRequest);
        return [
            'status' => $getUserCompetitionRequest['data']['status'],
            'score' => $getUserCompetitionRequest['data']['score'],
            'rank' => $getUserCompetitionRequest['data']['rank'],
            'user_competition_id' => $getUserCompetitionRequest['data']['id']
        ];
    }
}
