<?php

class FilemanagerController extends BaseController
{
    public function __construct()
    {
        $this->middleware('verifylogin');
        $this->middleware('verifyauthorizeduser');
        Session::put("nav-active", "storage");
    }

    public function browse()
    {
        $path = trim((string) Input::get("path"), "/");
        if ($path === "" || StoredFile::find($path, Input::get("expId")) === null) {
            $path = Session::get("username");
        }
        return View::make("files/browse", array("path" => $path, "experimentId" => Input::get("expId")));
    }

    public function get()
    {
        $file = StoredFile::find(Input::get("path"), Input::get("expId"));
        if ($file === null) {
            App::abort(404);
        }
        if (is_dir($file)) {
            $dataRoot = Config::get("pga_config.airavata")["experiment-data-absolute-path"];
            echo FileManager::get_content($dataRoot . "/", Input::get("path"));
        } else {
            return Response::make(file_get_contents($file), 200, array("Content-Type" => "text/plain"));
        }
    }

    public function download()
    {
        $file = Input::has("id")
            ? StoredFile::findDataProduct(Input::get("id"), Input::get("expId"))
            : StoredFile::find(Input::get("path"), Input::get("expId"));
        if ($file === null || !is_file($file)) {
            App::abort(404);
        }
        return Response::download($file);
    }
}
