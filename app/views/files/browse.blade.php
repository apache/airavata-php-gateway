@extends('layout.basic')

@section('page-header')
@parent
{{ HTML::style('css/filemanager.css')}}

@stop

@section('content')

    <div class="container">
        <div class="center-content">
            <br><br><br>
            <!-- js/filemanager.js replaces this by one of the next two once the files are known -->
            <p class="text-center" id="loading-files">Loading your files&hellip;</p>
            <div class="well text-center" id="empty-storage" style="display: none">
                <h3>You have no stored files</h3>
                <p>Files of your experiments will appear here.</p>
            </div>
            <div id="file-browser" style="display: none">
                <div class="well-sm" id="tools">
                    <a class="btn btn-default" id="refresh-button"><i class="icon-refresh"></i> Refresh</a>
                </div>

                <!-- breadcrumb -->
                <ol class="breadcrumb" id="breadcrumb"></ol>
                <!-- file manager view -->
                <div class="input-group"> <span class="input-group-addon">Filter</span>
                    <input id="filter-text" type="text" class="form-control" placeholder="Search Here...">
                </div>
                <br/>
                <table class="table table-hover table-condensed" id="filemanager"></table>
            </div>

            <!-- message box -->
            <div id="msgbox"></div>

        </div>
    </div>

@stop

@section('scripts')
@parent
{{ HTML::script('js/filemanager.js')}}

<script type="text/javascript">

    var PATH = {{ json_encode($path, JSON_HEX_TAG) }};
    var EXPERIMENT_ID = {{ json_encode($experimentId, JSON_HEX_TAG) }}; // through which the files of another user are read

    $(document).ready(function () {
        browse(PATH);
    });

</script>
@stop