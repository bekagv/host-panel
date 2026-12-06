<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\PanelController as P;
use App\Http\Controllers\HostingController as H;
Route::get('/',fn()=>response()->view('panel')->header('Cache-Control','no-store'))->name('login');
Route::get('/email/verify/{id}/{hash}',[H::class,'verifyEmail'])->middleware(['signed','throttle:10,1'])->name('verification.verify');
Route::get('/reset-password/{token}',fn($token)=>redirect('/?reset='.urlencode($token).'&email='.urlencode(request('email',''))))->name('password.reset');
Route::prefix('api/v1')->group(function(){
 Route::get('/session',[P::class,'session']);
 foreach(['login'=>[P::class,'login'],'verify'=>[P::class,'verify'],'register'=>[H::class,'register'],'resend'=>[H::class,'resend'],'forgot'=>[H::class,'forgot'],'reset'=>[H::class,'reset']] as $path=>$action)Route::post('/'.$path,$action)->middleware('throttle:5,1');
 Route::post('/logout',[P::class,'logout']);
 Route::middleware(['auth','verified'])->group(function(){
 Route::get('/overview',[H::class,'overview']);Route::get('/audit',[P::class,'audit']);
 Route::post('/redeem',[H::class,'redeem'])->middleware('throttle:10,1');
 Route::post('/tiers/{level}',[H::class,'tiers']);Route::post('/batch',[H::class,'batch']);Route::get('/codes',[H::class,'codes']);Route::post('/refund/{id}',[H::class,'refund']);Route::get('/customers',[H::class,'customers']);
 });
});
Route::prefix('api/v1')->middleware(['auth','verified','throttle:60,1'])->group(function(){
 $c=\App\Http\Controllers\CommercialController::class;
 Route::post('customers/{id}/verification',[$c,'verifyCustomer']);Route::post('customers/{id}/resend',[$c,'resendCustomer']);
 Route::get('support/categories',[$c,'categories']);Route::post('support/categories',[$c,'saveCategory']);
 Route::get('support/tickets',[$c,'tickets']);Route::post('support/tickets',[$c,'createTicket']);Route::get('support/tickets/{id}',[$c,'viewTicket']);Route::post('support/tickets/{id}/reply',[$c,'reply']);Route::post('support/tickets/{id}/status',[$c,'status']);
 Route::get('addons',[$c,'products']);Route::post('addons/{kind}',[$c,'saveProduct']);Route::get('stripe/settings',[$c,'stripe']);Route::post('stripe/settings/{mode}',[$c,'saveStripe']);Route::get('ips',[$c,'ips']);Route::post('ips',[$c,'addIp']);
});
Route::prefix('api/v1')->middleware(['auth','verified','throttle:60,1'])->group(function(){
 $n=\App\Http\Controllers\NodeController::class;
 Route::get('nodes',[$n,'index']);Route::post('nodes',[$n,'create']);Route::post('nodes/{id}/update',[$n,'update']);Route::post('nodes/{id}/revoke',[$n,'revoke']);Route::post('nodes/{id}/renew',[$n,'renew']);
});
Route::prefix('api/v1/agent')->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class])->group(function(){
 $n=\App\Http\Controllers\NodeController::class;
 Route::post('enroll',[$n,'enroll'])->middleware('throttle:10,1');Route::post('heartbeat',[$n,'heartbeat'])->middleware('throttle:120,1');
});
Route::prefix('api/v1')->middleware(['auth','verified','throttle:60,1'])->group(function(){
 $c=\App\Http\Controllers\ClusterController::class;
 Route::get('clusters',[$c,'index']);Route::post('clusters',[$c,'save']);Route::post('clusters/nodes/{id}',[$c,'capacity']);
});
Route::prefix('api/v1')->middleware(['auth','verified','throttle:30,1'])->group(function(){
 $p=\App\Http\Controllers\PlacementController::class;
 Route::get('placement',[$p,'index']);Route::post('placement/choose',[$p,'choose']);Route::post('placement/{id}/release',[$p,'release']);
});
Route::prefix('api/v1')->middleware(['auth','verified','throttle:30,1'])->group(function(){
 $p=\App\Http\Controllers\ProvisioningController::class;
 Route::get('provisioning',[$p,'index']);Route::post('provisioning/plan',[$p,'plan']);Route::post('provisioning/{id}/confirm',[$p,'confirm']);
});
Route::prefix('api/v1')->middleware(['auth','verified','throttle:60,1,websites'])->group(function(){
 $w=\App\Http\Controllers\WebsiteController::class;
 Route::get('websites',[$w,'index']);Route::post('websites',[$w,'create']);Route::post('websites/{id}/verify',[$w,'verify'])->middleware('throttle:10,1,dns-verification');Route::post('websites/{id}/settings',[$w,'settings']);
});
