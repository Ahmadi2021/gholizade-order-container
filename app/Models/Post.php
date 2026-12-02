<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Post extends Model
{
    use HasFactory;

    protected $table = "posts";
    protected $connection = "content_container";

    const PROFILE_LANDING = "profile_landing";
    const PLANNING_SYSTEM = "planning_system";
    const TELEGRAM_COURSE = "telegram_course";
    const CAMPAIGN_FLOW = "campaign_flow";
    const BUSINESS_VALUE = "business_value";
    const BUSINESS_CANVAS = "business_canvas";
    const BUSINESS_WHEEL = "business_wheel";
    const BUSINESS_PLAN = "business_plan";
    const IDEA = "idea";
    const CHECKLIST = "checklist";
    const CART_POSTAL = "cart_postal";
    const COMPETITION = "competition";
    const QUIZ = "quiz";
    const VIRTUAL_COURSE = "virtual_course";
    const BLOG = "blog";
    const PHYSICAL_PRODUCT = "physical_product";
    const SEMINAR = "seminar";
    const WEBINAR = "webinar";
    const COACHING_PLAN = "coaching_plan";
    const FAQ = "faq";
    const FREE_COURSE = "free_course";

    public function getUrl()
    {
        return match ($this->content_type) {
            self::BLOG => env('FRONT_APP_URL') . '/posts/' . $this->slug,//. $this->getCampaignFlowStepSlug(),
            self::VIRTUAL_COURSE => env('FRONT_APP_URL') . '/course/' . $this->slug,
            self::PHYSICAL_PRODUCT => env('FRONT_APP_URL') . '/product/' . $this->slug,
            self::SEMINAR, self::WEBINAR => env('FRONT_APP_URL') . '/seminars/' . $this->slug,
            self::FREE_COURSE => env('FRONT_APP_URL') . '/free-courses/' . $this->slug,
            self::QUIZ => env('FRONT_APP_URL') . '/quiz/' . $this->slug,//. $this->getCampaignFlowStepSlug(),
            self::FAQ => env('FRONT_APP_URL') . '/faq/' . $this->slug,
            self::CART_POSTAL => env('FRONT_APP_URL') . '/postCard/landing/' . $this->slug,
            self::COMPETITION => env('FRONT_APP_URL') . '/competition/' . $this->slug,//. $this->getCampaignFlowStepSlug(),
            self::CHECKLIST => env('FRONT_APP_URL') . "/checklist/" . $this->slug,
            self::IDEA => env('FRONT_APP_URL') . "/IdeaBank/" . $this->slug,
            self::COACHING_PLAN => env('FRONT_APP_URL') . "/coaching/" . $this->slug,
            self::BUSINESS_PLAN => env('FRONT_APP_URL') . "/business/" . $this->slug,
            self::BUSINESS_CANVAS => env('FRONT_APP_URL') . "/business/canvas/" . $this->slug,
            self::BUSINESS_VALUE => env('FRONT_APP_URL') . "/business/value/" . $this->slug,
            self::BUSINESS_WHEEL => env('FRONT_APP_URL') . "/business/wheel/" . $this->slug,
            self::CAMPAIGN_FLOW => env('FRONT_APP_URL') . "/flowLanding/" . $this->slug . '?welcome=1',
            self::PLANNING_SYSTEM => env('FRONT_APP_URL') . "/planningSystem/landing/" . $this->slug,
            self::PROFILE_LANDING => env('FRONT_APP_URL') . "/profile/landing/" . $this->slug,
            self::TELEGRAM_COURSE => env('FRONT_APP_URL') . "/landing/" . $this->slug,
            default => ""
        };
    }
}
