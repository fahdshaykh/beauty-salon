<?php







namespace App\Http\Controllers;







use Illuminate\Http\Request;



use Session;

use DateTime;
use DatePeriod;
use DateInterval;

use DB;




use Str;

use File;









class SettingController extends Controller



{

        /**
     * Restrict all user management routes to admin users only.
     * Using a route middleware closure so we don't rely on route definitions.
     */
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            if (! (auth()->user() && auth()->user()->hasRole('admin'))) {
                abort(403);
            }
            return $next($request);
        });
    }



    public function theme_settings()
    {   
        $settings = DB::table('company_settings')->where('company_id', auth()->user()->company_id)->first();
        $email = DB::table('email_settings')->where('company_id', auth()->user()->company_id)->get();

        return view('settings.theme_settings', compact('email', 'settings'));
    }







    public function theme_settings_edit($id)



    {



        $theme = DB::table('theme_settings')->where('company_id', auth()->user()->company_id)->get();



        return view('settings.theme_settings_edit',compact('theme'));



    }







    public function theme_settings_update(Request $request)



    {

        $id=auth()->user()->company_id;

       

        $this->validate($request, 

            [

                'site_name' => 'required',
                'financial_year'=>'required'

            ],

            [

                'site_name.required' => 'Please enter site name',
                'financial_year.required' => 'Please enter financial year',

            ],

        );

        if($request->site_logo){



            $validate = $request->validate([



                'site_logo' => 'mimes:jpeg,jpg,png,gif|required|max:2048',



            ]);

            //checking if logo already exist then delete previous logo

            $result =  DB::table('company_settings')->select('site_logo')->where('company_id', $id)->first(); 

            $image_path = public_path()."/company_thumbnail/".$result->site_logo;  // Value is not URL but directory file path

            if(File::exists($image_path)) {

                File::delete($image_path);

            }

            $image = $request->file('site_logo');

            $image_name = '';

            $destinationPath = public_path().'/company_thumbnail/';

            $image->move($destinationPath, $image_name = 'img_'.Str::random(15).'.'. $image->getClientOriginalExtension());

            shell_exec("convert $destinationPath -resize 250x100\! $image_name");

            $data['site_logo'] = $image_name;

            Session::put('site_logo', $image_name);



        }



        if($request->smart_logo){

           



            $validate = $request->validate([



                'smart_logo' => 'mimes:jpeg,jpg,png,gif|required|max:2048',



            ]);

            //checking if logo already exist then delete previous logo

            $result =  DB::table('company_settings')->select('smart_logo')->where('company_id', $id)->first(); 

           

            $image_path = public_path()."/company_thumbnail/".$result->smart_logo;  // Value is not URL but directory file path

            if(File::exists($image_path)) {

                File::delete($image_path);

            }

           

            $image = $request->file('smart_logo');

            $image_name = '';

            $destinationPath = public_path().'/company_thumbnail/';

            $image->move($destinationPath, $image_name = 'img_'.Str::random(15).'.'. $image->getClientOriginalExtension());

            shell_exec("convert $destinationPath -resize 250x100\! $image_name");

            $data['smart_logo'] = $image_name;

            Session::put('smart_logo', $image_name);



        }





        $data['site_name'] = $request->site_name;

        $data['smart_name'] = $request->smart_name;
        $data['financial_year'] = $request->financial_year;
        $data['timezone'] = $request->timezone;
        $data['currency_code']    = $request->currency_code;
        $data['currency_symbol']  = $request->currency_symbol;
        // $data['site_logo'] = time().$originalImage->getClientOriginalName();

        $data['company_id'] = auth()->user()->company_id;

        DB::table('company_settings')->where('company_id', $id)->update($data);

        return redirect('theme-settings')->with(['success'=>'Theme Setting updated successfully.']);

    }



    public function message_status(Request $request)
    {



        $data = $request->all();



        $data = $request->except('_token','_method');



        $id = $request->id;



        $data['message_permissions'] = $request->message_permissions;



        DB::table('company_settings')->where('company_id',$id)->update($data);



        return response()->json(['success'=>'Status changed successfully.']);



    }



    public function email_status(Request $request)
    {



        $data = $request->all();



        $data = $request->except('_token','_method');



        $id = $request->id;



        $data['email_permissions'] = $request->email_permissions;

        DB::table('company_settings')->where('company_id',$id)->update($data);



        return response()->json(['success'=>'Status changed successfully.']);



    }

    public function complete_email_status(Request $request)
    {
        $id = $request->id;
        $status = $request->complete_booking_email_permission;

        DB::table('company_settings')->where('company_id', $id)->update([
            'complete_booking_email_permission' => $status
        ]);

        return response()->json(['success' => 'Status changed successfully.']);
    }

    public function review_email_status(Request $request)
    {
        $companyId = auth()->user()->company_id;
        $status = (int) $request->input('review_email_permission', 0) === 1 ? 1 : 0;

        DB::table('company_settings')->where('company_id', $companyId)->update([
            'review_email_permission' => $status,
            'updated_at'              => now(),
        ]);

        return response()->json(['success' => 'Review link email setting updated successfully.']);
    }

    public function advance_payment_setting_status(Request $request)
    {
        $id = $request->id;
        $status = $request->advance_payment_permission;

        DB::table('company_settings')->where('company_id', $id)->update([
            'advance_payment_permission' => $status
        ]);

        return response()->json(['success' => 'Status changed successfully.']);
    }

    public function booking_inventory_setting_status(Request $request)
    {
        $id = $request->id;
        $status = $request->booking_inventory_permission;

        DB::table('company_settings')->where('company_id', $id)->update([
            'booking_inventory_permission' => $status
        ]);

        return response()->json(['success' => 'Status changed successfully.']);
    }

    public function tax_status(Request $request)



    {



        $data = $request->all();

    

        $data = $request->except('_token','_method');



        $company_id = auth()->user()->company_id;



        $data['tax_status'] = $request->tax_status;



        DB::table('company_settings')->where('company_id',$company_id)->update($data);



        return response()->json(['success'=>'Status changed successfully.']);



    }



    public function email_settings_update(Request $request)



    {

      

        $data = $request->except('_token','files');







        if($request->image){



            $validate = $request->validate([



                'image' => 'required|max:2048',



            ]);



            // $originalImage= $request->file('site_logo');



            // $thumbnailImage = Image::make($originalImage);



            // $thumbnailPath = public_path().'/company_thumbnail/';



            // // $originalPath = public_path().'/company/';



            // // $thumbnailImage->save($originalPath.time().$originalImage->getClientOriginalName());



            // $thumbnailImage->resize(250,100);



            // $thumbnailImage->save($thumbnailPath.time().$originalImage->getClientOriginalName());











            //new image code without package



            $image = $request->file('image');







            $image_name = rand(111111, 888999)*time() .'.'. $image->getClientOriginalExtension();



            $thumb_name = rand(111111, 888999)*time() .'.'. $image->getClientOriginalExtension();



            $destinationPath = public_path().'/email_logo/';







            $image->move($destinationPath, $image_name);



            $orgImgPath = $destinationPath. '/'.$image_name;



            $thumbPath = $destinationPath. '/'.$thumb_name;



            shell_exec("convert $orgImgPath -resize 250x100\! $thumbPath");



            $data['image'] = $image_name;



        }



        $id=auth()->user()->company_id;

        $data['company_id'] = auth()->user()->company_id;



        DB::table('email_settings')->where('company_id', $id)->update($data);



        return response()->json(['success'=>'Status changed successfully.']);



    }



    public function review_settings_edit(Request $request)



    {

        

        $review_settings = DB::table('review_settings')->where('company_id', auth()->user()->company_id)->get();



        return view('settings.review_edit',compact('review_settings'));



    }



    public function review_settings_update(Request $request)



    {

        $review = DB::table('company_settings')->where('company_id', auth()->user()->company_id)->update(['review_url' => $request->url]);



       

        return response()->json(['success'=>'URL updated successfully.']);

        



    }



    public function clicksend_update(Request $request)



    {

        $review = DB::table('company_settings')->where('company_id', auth()->user()->company_id)->update(['clicksend_username' => $request->clicksend_username, 'clicksend_password'=>$request->clicksend_password, 'clicksend_api_key'=>$request->clicksend_apikey, 'clicksend_returnaddress'=>$request->clicksend_returnaddress]);

       

        return response()->json(['success'=>'Clicksend credentials updated successfully.']);

        



    }



    public function socialmeida_update(Request $request)



    {

        $review = DB::table('company_settings')->where('company_id', auth()->user()->company_id)->update(['facebook' => $request->facebook, 'twitter'=>$request->twitter, 'instagram'=>$request->instagram]);

       

        return response()->json(['success'=>'Social Medai Links Updated Successfully.']);

        



    }

    public function tax_settings_update(Request $request)
    {

      

       $vat=$request->vat;

       $amount=$request->amount;

        $review = DB::table('company_settings')->where('company_id', auth()->user()->company_id)->update(['amount' => $amount ,'vat'=>$vat]);





        return response()->json(['success'=>'Tax Settings Updated successfully']);



    }


    //voodoosms settings update
    public function voodoosms_settings_update(Request $request)
    {

      

       $voodoosms_api_key = $request->voodoosms_api_key;

       $sms_count = $request->sms_count;

        $review = DB::table('company_settings')->where('company_id', auth()->user()->company_id)->update(['voodoosms_api_key' => $voodoosms_api_key ,'sms_count'=>$sms_count]);

        return response()->json(['success'=>'Voodoo SMS Settings Updated successfully']);



    }

    public function google_calendar_settings_update(Request $request)
    {
        $google_calendar_sync = $request->has('google_calendar_sync') ? 1 : 0;
        $google_calendar_id = $request->filled('google_calendar_id') ? trim($request->google_calendar_id) : null;
        $google_client_id = $request->filled('google_client_id') ? trim($request->google_client_id) : null;
        $google_client_secret = $request->filled('google_client_secret') ? trim($request->google_client_secret) : null;

        DB::table('company_settings')->where('company_id', auth()->user()->company_id)->update([
            'google_calendar_sync' => $google_calendar_sync,
            'google_calendar_id'   => $google_calendar_id,
            'google_client_id'     => $google_client_id,
            'google_client_secret' => $google_client_secret,
            'updated_at'           => now(),
        ]);

        return back()->with('success', 'Google credentials updated successfully! Connect your google calendar now.');
        // return response()->json(['success' => 'Google Calendar settings updated successfully.']);
    }

    public function review_status(Request $request)



    {



        $data = $request->all();



        $data = $request->except('_token','_method');



        $id =  auth()->user()->company_id;

 



        $data['review_permissions'] = $request->review_permissions;



        DB::table('company_settings')->where('company_id',$id)->update(['review_permissions'=>$request->review_permissions]);

        



        return response()->json(['success'=>'Status changed successfully.']);



    }



    public function booking_message_update(Request $request)



    {

  



        $data = $request->all();

      

       

        $data = $request->except('_token','_method');



        $id = auth()->user()->company_id;



        $data['booking_sms'] = $request->booking_sms;

        $data['re_sheduled_sms'] = $request->re_sheduled_sms;

        $data['survey_sms'] = $request->survey_sms;



        DB::table('company_settings')->where('company_id',$id)->update($data);



        return response()->json(['success' =>'Booking message updated successfully.']);

        



    }

    public function invoice_settings(Request $request){
  
        if($request->start_date!="" && $request->end_date!=""){
            // $affected = DB::table('service_bookings')
            // ->whereDate('due_date', '>=' , $request->start_date)
            // ->whereDate('due_date', '<=' , $request->end_date)
            //   ->update(['total_price' => 0]);
            
        
            return redirect('invoice-setting')->with('success', $affected.' Invoice Updated Successfully.');
        }
        return view('settings.invoice_setting');
    }




}



