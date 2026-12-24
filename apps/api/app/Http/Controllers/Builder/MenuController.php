<?php

namespace App\Http\Controllers\Builder;

use App\Builder\MenuBuilder;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class MenuController extends Controller
{
    public function __construct(private MenuBuilder $menus)
    {
    }

    public function index()
    {
        return response()->json($this->menus->menus());
    }

    public function show(Request $request, string $menu)
    {
        return response()->json($request->query('format') === 'raw' ? $this->menus->read($menu) : $this->menus->resolved($menu));
    }

    public function update(Request $request, string $menu)
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:120'],
            'items' => ['present', 'array'],
        ]);

        return response()->json($this->menus->save($menu, $data));
    }

    public function move(Request $request, string $menu)
    {
        $data = $request->validate([
            'uid' => ['required', 'string'],
            'parent' => ['nullable', 'string'],
            'position' => ['required', 'integer', 'min:0'],
        ]);

        return response()->json($this->menus->move($menu, $data['uid'], $data['parent'] ?? null, $data['position']));
    }
}
