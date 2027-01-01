<?php

namespace App\Http\Controllers;

use App\Models\Vehicle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class VehicleController extends Controller
{
    public function index(Request $request): View
    {
        return view('vehicles.index', [
            'vehicles' => $request->user()->vehicles()->withCount('bookings')->orderBy('registration')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge([
            'registration' => strtoupper(preg_replace('/\s+/', '', (string) $request->input('registration'))),
        ]);

        $data = $request->validate([
            'registration' => ['required', 'string', 'max:20', 'unique:vehicles,registration'],
            'type' => ['required', 'in:car,suv,two_wheeler,van'],
            'model' => ['nullable', 'string', 'max:80'],
            'color' => ['nullable', 'string', 'max:40'],
            'is_ev' => ['nullable', 'boolean'],
        ]);
        $data['is_ev'] = $request->boolean('is_ev');

        $request->user()->vehicles()->create($data);

        return redirect()->route('vehicles.index')->with('success', 'Vehicle added to your profile.');
    }

    public function edit(Request $request, Vehicle $vehicle): View
    {
        abort_unless($vehicle->user_id === $request->user()->id, 404);

        return view('vehicles.edit', ['vehicle' => $vehicle]);
    }

    public function update(Request $request, Vehicle $vehicle): RedirectResponse
    {
        abort_unless($vehicle->user_id === $request->user()->id, 404);

        $request->merge([
            'registration' => strtoupper(preg_replace('/\s+/', '', (string) $request->input('registration'))),
        ]);

        $data = $request->validate([
            'registration' => ['required', 'string', 'max:20', Rule::unique('vehicles', 'registration')->ignore($vehicle->id)],
            'type' => ['required', 'in:car,suv,two_wheeler,van'],
            'model' => ['nullable', 'string', 'max:80'],
            'color' => ['nullable', 'string', 'max:40'],
            'is_ev' => ['nullable', 'boolean'],
        ]);
        $data['is_ev'] = $request->boolean('is_ev');

        $vehicle->update($data);

        return redirect()->route('vehicles.index')->with('success', 'Vehicle details updated successfully.');
    }

    public function destroy(Request $request, Vehicle $vehicle): RedirectResponse
    {
        abort_unless($vehicle->user_id === $request->user()->id, 404);

        if ($vehicle->bookings()->exists()) {
            return back()->with('error', 'This vehicle is linked to a booking and cannot be removed.');
        }

        $vehicle->delete();

        return redirect()->route('vehicles.index')->with('success', 'Vehicle removed.');
    }
}
