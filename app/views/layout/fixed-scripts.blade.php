<!-- Jira Issue Collector - Report Issue -->

<script src="https://cdn.jsdelivr.net/npm/jquery@3.8.0/dist/jquery.min.js" crossorigin="anonymous"
        integrity="sha384-y+mmtWM/UTOfSHNDviSCB4KK3sjOB+d26CdhTfXdfo+iil53SyrMmplvPuHHGfaD"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@3.4.1/dist/js/bootstrap.min.js" crossorigin="anonymous"
        integrity="sha384-aJ21OjlMXNL5UyIl/XNwTMqvzeRMZH2w8c5cRVpzpU8Y5bApTppSuUkhZXN0VxHd"></script>

<script>
    $.ajaxPrefilter( function( options, originalOptions, jqXHR){
        if( !options.crossDomain)
            jqXHR.setRequestHeader( "X-CSRF-TOKEN", $("meta[name='csrf-token']").attr("content"));
    });
</script>

<!-- Jira Issue Collector - Request Feature -->
@if( isset( Config::get('pga_config.portal')['jira-help']))

    {{-- Only load these scripts if they have been configured (not empty string) --}}
    @if(Config::get('pga_config.portal')['jira-help']['report-issue-script'])
    <script type="text/javascript"
            src="{{ Config::get('pga_config.portal')['jira-help']['report-issue-script'] }}"></script>
    @endif

    @if(Config::get('pga_config.portal')['jira-help']['request-feature-script'])
    <script type="text/javascript"
            src="{{ Config::get('pga_config.portal')['jira-help']['request-feature-script'] }}"></script>
    @endif


    @if(Config::get('pga_config.portal')['jira-help']['report-issue-collector-id'] && Config::get('pga_config.portal')['jira-help']['request-feature-collector-id'])
    <script type="text/javascript">
        window.ATL_JQ_PAGE_PROPS = $.extend(window.ATL_JQ_PAGE_PROPS, {
            "{{ Config::get('pga_config.portal')['jira-help']['report-issue-collector-id'] }}": {
                "triggerFunction": function (showCollectorDialog) {
                    //Requries that jQuery is available!
                    jQuery("#report-issue").click(function (e) {
                        e.preventDefault();
                        showCollectorDialog();
                    });
                },fieldValues: {
                    email : typeof email !== 'undefined' ? email : "",
                    fullname : typeof fullName !== 'undefined' ? fullName : ""
                }
            },
            "{{ Config::get('pga_config.portal')['jira-help']['request-feature-collector-id'] }}": {
                "triggerFunction": function (showCollectorDialog) {
                    //Requries that jQuery is available!
                    jQuery("#request-feature").click(function (e) {
                        e.preventDefault();
                        showCollectorDialog();
                    });
                },fieldValues: {
                    email : typeof email !== 'undefined' ? email : "",
                    fullname : typeof fullName !== 'undefined' ? fullName : ""
                }
            }
        });
    </script>
    @endif
@endif
<script type="text/javascript">

$( document).ready( function(){
    var highest = null;
    $(".nav-tabs a").each(function () {  //find the height of your highest link
        var h = $(this).height();
        if (h > highest) {
            highest = $(this).height();
        }
    });

    $(".nav-tabs a").height(highest);  //set all your links to that height.


    // not letting users to add only spaces in text boxes.
    $("body").on("blur", ".form-control", function () {
        $(this).val($.trim($(this).val()));
    });

    //find users' current time.
    if ("{{ Session::get('user_time') }}".length == 0) {
        var visitortime = new Date();
        var visitortimezone = visitortime.getTimezoneOffset() / 60;
        $.ajax({
            type: "GET",
            url: "{{URL::to('/')}}/setUserTimezone",
            data: 'timezone=' + visitortimezone,
            success: function () {
                //location.reload();
            }
        });
    }
});
</script>