<?php
namespace App\Http\Controllers\Auth;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
class TwoFactorController extends Controller {
 public function index(Request $request) { return response()->json(['message'=>'This workflow needs a dedicated verified service.'],501); }
}
