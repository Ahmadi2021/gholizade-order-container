<?php

namespace App\Http\Controllers\Api\v1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Transmission\StoreTransmissionRequest;
use App\Http\Requests\Transmission\UpdateTransmissionRequest;
use App\Http\Resources\Transmission\TransmissionCollection;
use App\Http\Resources\Transmission\TransmissionDetailResource;
use App\Models\Transmission;
use App\Models\TransmissionProvincePrice;
use App\Models\TransmissionZonePrice;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Response;

class TransmissionController extends Controller
{
    private Transmission|Builder|Collection|null $transmission = null;

    public function index(Request $request): JsonResponse
    {
        $transmissions = Transmission::query();
        if ($request->has('filters')) {
            foreach ($request->filters as $column => $filter) {
                if (is_array($filter) and count($filter)) {
                    $transmissions = $transmissions->whereIn($column, $filter);
                }
            }
        }
        if ($request->has('order')) {
            $order = $request->order == 'ascend' ? 'asc' : 'desc';
            $transmissions = $transmissions->orderBy($request->input('columnKey'), $order);
        }
        $transmissions = new TransmissionCollection($transmissions->paginate($request->input('pagination.pageSize')));
        return Response::json(['data' => $transmissions]);

    }

    public function detail(Request $request): TransmissionDetailResource
    {
        $transmission = Transmission::query()->find($request->transmission_id);
        return new TransmissionDetailResource($transmission);
    }

    /**
     * Storing transmission and other related tables properties
     * @param StoreTransmissionRequest $request
     * @return JsonResponse
     */
    public function store(StoreTransmissionRequest $request): JsonResponse
    {
        try {
            DB::beginTransaction();
            $this->storeTransmission($request);
            if ($request->pricing_type == Transmission::BY_LOCATION) {
                $this->storeLocationPrice($request);
                $this->transmission->price = 0;
                $this->transmission->save();
            }
            DB::commit();
            return Response::json(['status' => 'success']);
        } catch (Exception $exception) {
            DB::rollBack();
            Log::error(message: "Line:" . $exception->getLine() . PHP_EOL . "Message:" . $exception->getMessage() . PHP_EOL . "Code:" . $exception->getCode() . PHP_EOL . "File:" . $exception->getFile());
            return response()->json(data: ["status" => "error", "message" => "خطا در ذخیره هزینه ارسال"], status: 422);
        }
    }

    /**
     * Updating Transmission properties and other related tables
     * @param UpdateTransmissionRequest $request
     * @return JsonResponse
     */
    public function update(UpdateTransmissionRequest $request): JsonResponse
    {
        try {
            DB::beginTransaction();
            $this->transmission = Transmission::query()->find($request->transmission_id);
            $this->updateTransmission($request);
            if ($request->has("pricing_type") and $request->input('pricing_type') == Transmission::BY_LOCATION)
                $this->updateLocationPrice($request);
            DB::commit();
            return Response::json(['status' => 'success']);
        } catch (Exception $exception) {
            DB::rollBack();
            Log::error(message: "Line:" . $exception->getLine() . PHP_EOL . "Message:" . $exception->getMessage() . PHP_EOL . "Code:" . $exception->getCode() . PHP_EOL . "File:" . $exception->getFile());
            return response()->json(data: ["status" => "error", "message" => "خطا در بروزرسانی هزینه ارسال"], status: 422);
        }
    }

    /**
     * Soft deleting the transmission-rate
     * @param Request $request
     * @return JsonResponse
     */
    public function destroy(Request $request): JsonResponse
    {
        Transmission::query()->where('id', $request->transmission_id)->delete();
        return Response::json(['status' => 'success']);
    }

    /**
     * Storing location properties
     * by pricing-type
     * @param StoreTransmissionRequest $request
     * @return void
     */
    private function storeLocationPrice(StoreTransmissionRequest $request): void
    {
        if ($request->has('for_tehran') and $request->input('for_tehran') == 'active' and $request->has('zone')) {
            $model = new TransmissionZonePrice();
            $model->price = str_replace(',', '', $request->price);
            $model->zone = $request->zone;
            $model->transmission_id = $this->transmission->id;
            $model->save();
        } elseif ($request->has('for_other_cities') and $request->input('for_other_cities') == 'active' and $request->has('provience_id')) {
            $province = new TransmissionProvincePrice();
            $province->price = str_replace(',', '', $request->price);
            $province->provience_id = $request->provience_id;
            $province->city_id = $request->city_id;
            $province->transmission_id = $this->transmission->id;
            $province->save();
        }
    }

    /**
     * Storing transmission properties
     * @param StoreTransmissionRequest $request
     * @return void
     */
    private function storeTransmission(StoreTransmissionRequest $request): void
    {
        $this->transmission = new Transmission();
        $this->transmission->title = $request->title;
        $this->transmission->take_address = ($request->take_address == 'true');
        $this->transmission->picture = $request->picture;
        $this->transmission->description = $request->description;
        $this->transmission->price = str_replace(',', '', $request->price);
        $this->transmission->pricing_type = $request->pricing_type;
        $this->transmission->free_for_minimum_price = str_replace(',', '', $request->free_transmission);
        $this->transmission->for_tehran = ($request->for_tehran == 'active');
        $this->transmission->for_other_cities = ($request->for_other_cities == 'active');
        $this->transmission->status = $request->status;
        $this->transmission->save();
    }

    /**
     * Updating transmission properties
     * @param UpdateTransmissionRequest $request
     * @return void
     */
    private function updateTransmission(UpdateTransmissionRequest $request): void
    {
        $this->transmission->title = $request->title ?? $this->transmission->title;
        $this->transmission->description = $request->description ?? $this->transmission->description;
        $this->transmission->picture = $request->picture ?? $this->transmission->picture;
        $this->transmission->price = ($request->price) ? str_replace(',', '', $request->price) : $this->transmission->price;
        $this->transmission->pricing_type = $request->pricing_type ?? $this->transmission->pricing_type;
        $this->transmission->take_address = ($request->take_address)
            ? ($request->take_address == 'true')
            : $this->transmission->take_address;
        $this->transmission->for_tehran = ($request->for_tehran)
            ? ($request->for_tehran == 'active')
            : $this->transmission->for_tehran;
        $this->transmission->for_other_cities = ($request->for_other_cities)
            ? ($request->for_other_cities == 'active')
            : $this->transmission->for_other_cities;
        $this->transmission->free_for_minimum_price = ($request->free_transmission)
            ? str_replace(',', '', $request->free_transmission)
            : $this->transmission->free_for_minimum_price;

        $this->transmission->status = $request->status ?? $this->transmission->status;
        $this->transmission->save();
    }

    /**
     * Updating location properties
     * by replacing previous values
     * with new values
     * @param UpdateTransmissionRequest $request
     * @return void
     */
    private function updateLocationPrice(UpdateTransmissionRequest $request): void
    {
        if ($request->has('for_tehran') and $request->input('for_tehran') == 'active' and $request->has('zone')) {
            $this->transmission->zone?->delete();
            $this->transmission->province?->delete();
            $model = new TransmissionZonePrice();
            $model->price = str_replace(',', '', $request->price);
            $model->zone = $request->zone;
            $model->transmission_id = $this->transmission->id;
            $model->save();
        } elseif ($request->has('for_other_cities') and $request->input('for_other_cities') == 'active' and $request->has('province_id')) {
            $this->transmission->province?->delete();
            $this->transmission->zone?->delete();
            $province = new TransmissionProvincePrice();
            $province->price = str_replace(',', '', $request->price);
            $province->provience_id = $request->province_id;
            $province->city_id = $request->city_id;
            $province->transmission_id = $this->transmission->id;
            $province->save();
        }
    }
}
