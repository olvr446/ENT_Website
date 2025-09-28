<?php 
session_start();
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);


$name = [];
$email = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST'){
	$function = $_POST['function'] ?? '';
	error_log("Received function: " . $function);
	
	$all_functions = ['store_personal_details', 'store_dates_and_days', 'reset_schedule', 'store_price', 
	'reset_price', 'store_stars', 'reset_stars', 'store_location', 'reset_location', 
	'store_speciality', 'reset_speciality', 'get_results', 'store_sort_type', 'reset_all_sessions'];
	if (in_array($function, $all_functions) && function_exists($function)){
		echo $function();
	} else {
        echo "Invalid action";   
    }
    exit;
}

function store_personal_details() {
	global $name;
	global $email;
	$email = trim($_POST['email'] ?? '');
	$name["firstname"] = trim($_POST['fname'] ?? '');
	$name["surname"] = trim($_POST['sname'] ?? '');
}

function store_dates_and_days() {
	$_SESSION['dates'] = !empty($_POST['dates']) ? $_POST['dates'] : [];
	$_SESSION['days'] = !empty($_POST['days']) ? $_POST['days'] : [];
}

function reset_schedule() {
	$_SESSION['dates'] = [];
	$_SESSION['days'] = [];
}

function store_price() {
	$_SESSION['min_price'] = isset($_POST['min_price']) ? trim($_POST['min_price']) : 120.00;
	$_SESSION['max_price'] = isset($_POST['max_price']) ? trim($_POST['max_price']) : 220.00;
}

function reset_prices() {
	$_SESSION['min_price'] = 120.00;
	$_SESSION['max_price'] = 220.00;
}

function store_stars() {
	$_SESSION['star_level'] = isset($_POST['star_level']) ? trim($_POST['star_level']) : 0;
}

function reset_stars() {
	$_SESSION['star_level'] = 0;
}

function store_location() {
	$_SESSION['lat'] = isset($_POST['lat']) ? trim($_POST['lat']) : null;
	$_SESSION['long'] = isset($_POST['lng']) ? trim($_POST['lng']) : null;
}

function reset_location() {
	$_SESSION['lat'] = null;
	$_SESSION['long'] = null;
}

function store_speciality() {
	$_SESSION['speciality'] = isset($_POST['speciality']) ? trim($_POST['speciality']) : '';
}

function reset_speciality() {
	$_SESSION['speciality'] = '';
}

function store_sort_type() {
	$_SESSION['sort_type'] = isset($_POST['sort_type']) ? trim($_POST['sort_type']) : '';
	ob_start();
    get_results();
    $output = ob_get_clean();
    return $output;
}

function reset_store_type() {
	$_SESSION['sort_type'] = '';
}

function get_distance($marker_lat, $marker_long, $clinic_lat, $clinic_long) {
	if ($marker_lat != null && $marker_long != null){
		$radius = 6378;
		$radian_lat = deg2rad($clinic_lat - $marker_lat);
		$radian_long = deg2rad($clinic_long - $marker_long);
	
		$angle_part = (sin($radian_lat / 2) * sin($radian_lat / 2)) + 
			 	(cos(deg2rad($clinic_lat)) * cos(deg2rad($marker_lat)) *
			 	sin($radian_long / 2) * sin($radian_long / 2));		 
		$central_angle = 2 * atan2(sqrt($angle_part), sqrt(1 - $angle_part));
	
		$distance = round(($radius * $central_angle), 1);
		return ":<br> $distance KM Away";
	}
}

function reset_all_sessions() {
	reset_schedule();
	reset_location();
	reset_prices();
	reset_stars();
	reset_speciality();
	reset_store_type();
    ob_start();
    get_results();
    $output = ob_get_clean();
    return $output;
	
}

function get_results() {
	include "db-config.php";
	$conn = mysqli_connect($servername, $username, $password, $dbname);
	if (!$conn) {
		die("Connection failed: " . mysqli_connect_error());
	}
	
	if ($_SESSION['lat'] != null) {
		$status = '';
	} else {
		$status = 'disabled';
	}
	
	$sql = "
		SELECT consultants.name AS consultant_name, 
       		specialities.speciality AS speciality, 
       		consultants.consultation_fee AS fee,
       		GROUP_CONCAT(
       			DISTINCT CASE
       				WHEN consultant_schedule.weekday = 0 THEN ' Mon' 
       				WHEN consultant_schedule.weekday = 1 THEN ' Tue' 
                   	WHEN consultant_schedule.weekday = 2 THEN ' Wed' 
                   	WHEN consultant_schedule.weekday = 3 THEN ' Thu' 
                   	WHEN consultant_schedule.weekday = 4 THEN ' Fri'  
                   	ELSE 'Unknown'
                END
            	ORDER BY consultant_schedule.weekday
            )  AS day, 
      		AVG(reviews.score) AS stars, 
       		clinics.name AS clinic, 
       		clinics.latitude AS clinic_lat, 
       		clinics.longitude AS clinic_long 
		FROM consultants
		JOIN specialities ON consultants.speciality_id = specialities.id
		JOIN consultant_schedule ON consultants.id = consultant_schedule.consultant_id
		JOIN reviews ON consultants.id = reviews.consultant_id
		JOIN clinics ON consultants.clinic_id = clinics.id";
		
		if (!empty($_SESSION['dates']) && is_array($_SESSION['dates'])) {
			$dates_list = "'" . implode("', '", $_SESSION['dates']). "'";
			$sql .= " 
			LEFT JOIN bookings ON consultants.id = bookings.consultant_id 
				AND bookings.booking_date IN ({$dates_list})";
        }
        $sql .= " 
        WHERE consultants.consultation_fee BETWEEN {$_SESSION['min_price']} AND {$_SESSION['max_price']}";
		
	if (!empty($_SESSION['speciality'])) {	
		$speciality = mysqli_real_escape_string($conn, $_SESSION['speciality']);
		$sql .= "
		AND specialities.speciality = '{$speciality}'";
	}
	if (!empty($_SESSION['days'])) {
		$days_list = "'" . implode("', '", $_SESSION['days']) . "'";
		
		$sql .= "
		AND consultant_schedule.weekday IN ({$days_list})
		AND bookings.consultant_id IS NULL";
	}
	$sql .= "
		GROUP BY consultants.name, specialities.speciality, consultants.consultation_fee, clinics.name, clinics.latitude, clinics.longitude
		HAVING stars >= {$_SESSION['star_level']}";
		
	if (!empty($_SESSION['sort_type']) && $_SESSION['sort_type'] != 'distance') {
		$sql .= "
			ORDER BY {$_SESSION['sort_type']};";
	}

			
	$result = mysqli_query($conn, $sql);
	if (mysqli_num_rows($result) > 0) {
		echo "<div class = 'container-fluid' id = 'table_container'>";
		echo "<div class = 'table-responsive'>";
		echo "<table class = 'table table-striped' id = 'results_table'>";
		echo "<thead>";
		echo "<tr>
				<th> Consultant Name </th>
				<th> Speciality </th>
				<th> Price </th>
				<th> Schedule </th>
				<th> Rating </th>
				<th> Location </th>
				<th> Select Consultant </th>
			</tr>";
		echo "</thead>";
		echo "<tbody>";
		while($row = mysqli_fetch_array($result)) {
			echo "<tr>";
				echo "<td>".htmlspecialchars($row['consultant_name'])."</td>";
				echo "<td>".htmlspecialchars($row['speciality'])."</td>";
				echo "<td id = 'fees_result'>".htmlspecialchars($row['fee'])."</td>";
				echo "<td id = 'schedule_result'>".htmlspecialchars($row['day'])."</td>";
				echo "<td id = 'review_result'>".htmlspecialchars(round($row['stars'], 1))."</td>";
				echo "<td>".htmlspecialchars($row['clinic'])."<span class = 'displaying_distance'>".get_distance($_SESSION['lat'], 
					$_SESSION['long'], $row['clinic_lat'], $row['clinic_long'])."</span></td>";
				echo "<td><button type = 'button' class = 'btn btn-success'> Book </button></td>";
			echo "</tr>";
		}
		echo "</tbody>";
		echo "</table>";
		echo "</div>";
		echo "</div>";
	}

}

?>
<!doctype html>
<html lang="en">
<head>
	<meta charset="utf-8">
  	<meta name="viewport" content="width=device-width, initial-scale=1.0">
  	<title>ENT</title>
  	
 	<link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;700;800&display=swap" rel="stylesheet">
	<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
	<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
	<link rel = "stylesheet" href = "style.css">
	<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
	<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
	<script src="https://cdn.jsdelivr.net/npm/moment@2.29.1/moment.min.js"></script>
	<script src="https://cdnjs.cloudflare.com/ajax/libs/moment-timezone/0.5.34/moment-timezone-with-data.min.js"></script>
	<script src = "https://ajax.googleapis.com/ajax/libs/jquery/3.7.1/jquery.min.js"></script>
</head>

<body>
<div class = "top_bar fixed-top">
	<div class = 'container-fluid mt-3'>
		<div class = 'dropdown' id = "top_bar_dropdown">
			<button type = "button" class = "btn btn-primary dropdown-toggle" data-bs-toggle = "dropdown"> Open Panel ≡ </button>
			<ul class = "dropdown-menu">
				<li><div class = 'dropdown-item' id = 'home_page'>Home Page</div></li>
				<li><div class = 'dropdown-item' id = 'make_appointment'>Make Appointment</div></li>
				<li><div class = 'dropdown-item' id = 'contact_us'>Contact Us</div></li>
			</ul>
		</div>
		<div id = "logo_and_top_text">
			<img src = "images/ENT_Logo.jpg" id = "logo">
			<h2 id = "top_text"> EARS NOSE & THROAT </h2>
		</div>
		<button type = "button" class = "btn back_btn disabled" onclick = "go_back(1)"> << Back </button>
	</div>
</div>
<div class = "container-fluid page" id = "welcome_page">
	<div class = "page_text">
		<div class="intro_msg container-fluid mt-3 p-2">
			<h1> Welcome To ENT </h1>
			<p> Choose the Right Consultant, Every Time </p>
		</div>
		<div class = "container-fluid info_boxes">
			<div class = "container info_box" id = "box1">
				<div class = "box_header">
					<h3> Trusted Specialists, 
						<br> 
						Tailored for You </h3>
				</div>
				<hr>
				<div class = "box_text">
					<p> We take the time to understand your situation & needs. 
						<br> 
						Whether you're seeking answers or ongoing support, 
						one of our <span class = "highlight_text">32 specialists</span> 
						will work closely with you to ensure you're in the best hands. </p>
				</div>
			</div>
			<div class = "container info_box" id = "box2">
				<div class = "box_header">
					<h3> Expert Care, 
						<br> 
						Close To Home </h3>
				</div>
				<hr>
				<div class = "box_text">
					<p> With a network of <span class = "highlight_text">8 clinics</span> 
						spread throughout the country, we ensure that trusted care is never far from home.
						<br> 
						Each location is staffed by experienced specialists dedicated to providing consistent, 
						high-quality service. </p>
				</div>
			</div>
			
			<div class = "container info_box" id = "box3">
				<div class = "box_header">
					<h3> Affordable Expertise,
						<br> 
						When You Need It Most </h3>
				</div>
				<hr>
				<div class = "box_text">
					<p> Quality healthcare shouldn't come with a hefty price tag. 
						<br>
						We'll connect you with experienced medical consultants at an affordable cost. 
						With prices ranging from as little as <span class = "highlight_text"> £120.00 </span>, 
						we're here to make world-class medical advice accessible to everyone. </p>
				</div>
			</div>
		</div>
	</div>
	<div class = "welcome_page_contents">
		<div class = "container-fluid mt-3 welcome_form_container">
			<div class = "container-fluid pt-3" id = "welcome_prompt">
				<h2> Find the best consultant for you </h2>
				<p>Please enter your details below: </p>
			</div>
			<div class = "container-fluid form_container">
				<form id = "personal_details_form">
					<input type = "hidden" name = "function" value = "store_personal_details">
					<label for = "fname"> First Name: </label>
					<input type = "text" id = "fname" name = "fname" pattern = "[A-Za-z]{3,}" title = "Firstname must be at least three characters" required>
					<label for = "sname"> Last Name: </label>
					<input type = "text" id = "sname" name = "sname" pattern = "[A-Za-z]{3,}" title = "Surname must be at least three characters" required>
					<label for = "email"> Email: </label>
					<input type = "email" id = "email" name = "email" class = "mail" required>
					<label for = "confirm_email"> Confirm Email: </label>
					<input type = "email" id = "confirm_email" name = "confirm_email" class = "mail" required>
			
					<div class = "submit_button_container">
						<input type = "submit" id = "personal_details_submit" value = "Submit">
					</div>
				</form>
			</div>
		</div>
	</div>
</div>
<div class = "container-fluid page" id = "consultant_category_page">
	<div class = "container-fluid cc_box_container">
		<div class = "container info_box" id = "consultant_category_box">
			<div class = "box-header">
				<h3> Help Us Find The Perfect Consultant For You </h3>
				<p> We use the 5 categories below to pick out our most suited consultants </p>
			</div>
			<hr>
			<div class = "box_text">
				<p> Select a tab, enter your preferences and click <span class = "highlight_text"> Submit </span>
					<br>
					Leave any tabs that don't affect your preferences blank
					</p>
			</div>
		</div>
	</div>
	<div class = "container-fluid btn-group" id = "consultant_category_tabs">
		<button type = "button" class = "btn btn-secondary tab main_tab selected" id = "schedule_tab" onclick = "open_tab('schedule')"> Consultant Schedule </button>
		<button type = "button" class = "btn btn-secondary tab main_tab" id = "location_tab" onclick = "open_tab('location')"> Clinic Location </button>
		<button type = "button" class = "btn btn-secondary tab main_tab" id = "fees_tab" onclick = "open_tab('fees')"> Consultant Fees </button>
		<button type = "button" class = "btn btn-secondary tab main_tab" id = "reviews_tab" onclick = "open_tab('reviews')"> Reviews </button>
		<button type = "button" class = "btn btn-secondary tab main_tab" id = "specialities_tab" onclick = "open_tab('specialities')"> Specialities </button>
	</div>
	<div class = "container-fluid tab_content_container">
		<div class = "tab_content" id = "schedule">
			<div class = "container-fluid tab_content_and_button">
				<h3> Select your preferred days of the week for an appointment: </h3>
				<div class = "buttons_container">
					<div class = "submit_button_container" id = "schedule_submit">
						<button type = "button" class = "btn btn-success" id = "schedule_button" disabled> Submit </button>
					</div>
					<div class = "clear_button_container">
						<button type = "button" class = "btn btn-warning clear_tab" id = "reset_schedule"> Clear </button>
					</div>
				</div>
			</div>
			<hr>
			<input type = "text" id = "calendar" placeholder = "Select dates">
		</div>
	</div>
	<div class = "container-fluid tab_content_container">
		<div class = "tab_content" id = "location">
			<div class = "container-fluid tab_content_and_button">
				<h3> Enter your address or Place a marker below:</h3>
				<div class = "buttons_container">
					<div class = "submit_button_container" id = "location_submit">
						<button type = "button" class = "btn btn-success" id = "location_button" disabled> Submit </button>
					</div>
					<div class = "clear_button_container">
						<button type = "button" class = "btn btn-warning clear_tab" id = "reset_location"> Clear </button>
					</div>
				</div>
			</div>
			<hr>
			<div class = "container-fluid px-3 address_container">
				<div class = "form-group">
					<label for = "address"> Address: </label>
					<input type = "text" class = "form-control" id = "address" placeholder = "Enter address...">
				</div>
				<button type = "button" class = "btn btn-success"> Place Marker </button>
			</div>
			<div id = "map"></div>
		</div>
	</div>
	<div class = "container-fluid tab_content_container">
		<div class = "tab_content" id = "fees">
			<div class = "container-fluid tab_content_and_button">
				<h3> Select Price Range: </h3>
				<div class = "buttons_container">
					<div class = "submit_button_container" id = "price_range_submit">
						<button type = "button" class = "btn btn-success" id = "price_range_button" disabled> Submit </button>
					</div>
					<div class = "clear_button_container">
						<button type = "button" class = "btn btn-warning clear_tab" id = "reset_prices"> Clear </button>
						
					</div>
				</div>
			</div>
			<hr>
			<div id = "price_slider">
				<div id = "display_price">
					<div id = "display_min_price">
						<h4> Min Price: </h4>
						<p><span id = "min_value"> £120.00 </span></p> 
					</div>
					<div id = "display_max_price">
						<h4> Max Price: </h4>
						<p><span id = "max_value"> £220.00 </span></p>
					</div>
				</div>
				<input type = "range" min = "120.00" max = "220.00" value = "120.00" id = "min_price">
				<input type = "range" min = "120.00" max = "220.00" value = "220.00" id = "max_price">
			</div>
		</div>
	</div>
	<div class = "container-fluid tab_content_container">
		<div class = "tab_content" id = "reviews">
			<div class = "container-fluid tab_content_and_button">
				<h3> Enter your minimum rating requirement: </h3>
				<div class = "buttons_container">
					<div class = "submit_button_container" id = "star_review_submit">
						<button type = "button" class = "btn btn-success" id = "star_review_button" disabled> Submit </button>
					</div>
					<div class = "clear_button_container">
						<button type = "button" class = "btn btn-warning clear_tab" id = "reset_stars"> Clear </button>
					</div>
				</div>
			</div>
			<hr>
			<div class = "container" id = "stars">
				<input type = "radio" id = "star1" name = "rating" value = "1">
				<label for = "star1" class = "star_label"> &#9733; </label>
				
				<input type = "radio" id = "star2" name = "rating" value = "2">
				<label for = "star2" class = "star_label"> &#9733; </label>
			
				<input type = "radio" id = "star3" name = "rating" value = "3">
				<label for = "star3" class = "star_label"> &#9733; </label>
				
				<input type = "radio" id = "star4" name = "rating" value = "4">
				<label for = "star4" class = "star_label"> &#9733; </label>
				
				<input type = "radio" id = "star5" name = "rating" value = "5">
				<label for = "star5" class = "star_label"> &#9733; </label>
			</div>
		</div>
	</div>
	<div class = "container-fluid tab_content_container">
		<div class = "tab_content" id = "specialities">
			<div class = "container-fluid tab_content_and_button">
				<h3> Select a tab & click the affected part: <div id = "affected_part_name">&nbsp;</div></h3>
				<div class = "buttons_container">
					<div class = "submit_button_container" id = "specialities_submit">
						<button type = "button" class = "btn btn-success" id = "specialities_button" disabled> Submit </button>
					</div>
					<div class = "clear_button_container">
						<button type = "button" class = "btn btn-warning clear_tab" id = "reset_speciality"> Clear </button>
					</div>
				</div>
			</div>
			<hr>
			<div class = "container-fluid btn-group" id = "inner_tabs">
				<button type = "button" class = "btn btn-secondary tab inner_tab" id = "adult_tab" onclick = "open_tab('adult')"> Adult </button>
				<button type = "button" class = "btn btn-secondary tab inner_tab" id = "paediatrics_tab" onclick = "open_tab('paediatrics')"> Paediatrics </button>
				<button type = "button" class = "btn btn-secondary tab inner_tab" id = "other_tab" onclick = "open_tab('other')"> Other </button>
			</div>
			<div class = "tab_content" id = "adult">
				<div class = "face" id = "man_face">
					<img src = "images/Man_Smiling.jpg" class = "face_map">
					<div class = "click_part" id = "ear1">
						<img src = "images/left_ear.png" class = "click_img" data-toggle = "tooltip" title = "Otology(Ear & Balance)">
					</div>
					<div class = "click_part" id = "ear2">
						<img src = "images/right_ear.png" class = "click_img" data-toggle = "tooltip" title = "Otology(Ear & Balance)">
					</div>
					<div class = "click_part" id = "nose">
						<img src = "images/nose.png" class = "click_img" data-toggle = "tooltip" title = "Rhinology(Nose & Sinuses)">
					</div>
					<div class = "click_part" id = "throat">
						<img src = "images/throat.png" class = "click_img" data-toggle = "tooltip" title = "Laryngology(Voice & Swallowing Disorders)">
					</div>
				</div>
			</div>
			<div class = "tab_content" id = "paediatrics">
				<div class = "face" id = "kid_face">
					<img src = "images/Kid_Smiling.jpg" class = "face_map" >
					<div class = "click_part" id = "k_ear1" >
						<img src = "images/kid_left_ear.png" class = "click_img" data-toggle = "tooltip" title = "Paediatric ENT: Otology(Ear & Balance)">
					</div>
					<div class = "click_part" id = "k_ear2">
						<img src = "images/kid_right_ear.png" class = "click_img" data-toggle = "tooltip" title = "Paediatric ENT: Otology(Ear & Balance)">
					</div>
					<div class = "click_part" id = "k_nose">
						<img src = "images/kid_nose.png" class = "click_img" data-toggle = "tooltip" title = "Paediatric ENT: Rhinology(Nose & Sinuses)">
					</div>
					<div class = "click_part" id = "k_throat">
						<img src = "images/kid_throat.png" class = "click_img" data-toggle = "tooltip" title = "Paediatric ENT: Laryngology(Voice & Swallowing Disorders)">
					</div>
				</div>
			</div>
			<div class = "tab_content" id = "other">
				<div class = "other_info" id = "cancer_info">
					<img src = "images/cancer_pic.jpg" class = "other_images" id = "cancer_pic">
					<button class = "other_img_text" id = "cancer_text"> Cancer & Complex Surgery </button>
				</div>
				<div class = "other_info" id = "allergy_info">
					<img src = "images/allergies_pic.jpg" class = "other_images" id = "allergies_pic">
					<button class = "other_img_text" id = "allergy_text"> Allergies </button>
				</div>
			</div>
		</div>
	</div>
	<div class = "container-fluid my-3 px-4">
		<div class = "buttons_container" id = "result_buttons_container">
			<div class = "container" id = "get_results_container">
				<button type = "button" class = "btn btn-success" id = "get_results_button">Get Results </button>
			</div>	
			<div class = "container clear_button_container">
				<button type = "button" class = "btn btn-warning" onclick = "reset_all()"> Clear All </button>
			</div>
		</div>
	</div>
</div>
<div class = "page" id = "results_page">
	<div class = "container-fluid" id = "results">
		<div class = 'container-fluid mt-3 results_content_and_button'>
			<h3> Here Are All The Results We Found: </h3>
			<div class = 'dropdown'>
    			<button type = "button" class = "btn btn-primary dropdown-toggle" data-bs-toggle = "dropdown"> Sort By: </button>
    			<button type= "button" class="btn btn-danger" onclick = "reset_all_sessions()">Clear Preferences</button>
    			<ul class = 'dropdown-menu'>
      				<li><div class = 'dropdown-item' id = 'l-h' onclick = "sort_items('fee ASC')">Price: Low to High</div></li>
      				<li><div class = 'dropdown-item' id = 'h-l' onclick = "sort_items('fee DESC')">Price: High to Low</div></li>
      				<li><div class = 'dropdown-item' id = 'rating_item' onclick = "sort_items('stars DESC')">Rating</div></li>
      				<li><div class = 'dropdown-item disabled' id = 'closest' onclick = "sort_table()">Closest to you</div></li>
   				</ul>
  			</div>
  		</div>
	</div>
</div>

<footer class = "page_footer mt-auto">
	<div class = "footer_details container-fluid p-3">
		<h5> Contact Us </h5>
		<a href = "mailto:contact@example.com?subject=Contact Us" class = "mail_link">
    		<p> - Email: o.glover3-24@student.lboro.ac.uk </p>
    	</a>
   		<p> - Phone: +44 7900000001 </p>
    	<p> - Address: LE11 3UA, Telford Hall, Loughborough University </p>
  	</div>
 	<div class = "company_name p-3 ">
  		© 2025 F423894 LTD
 	</div>
</footer>

<script>
// Initialising Tooltips
$(document).ready(function() {
	$('[data-toggle = "tooltip"]').tooltip(); 
});
//****************************************************************************************

// Shrinking Top Bar when Scrolling
$(window).on("scroll", function () {
  if ($(window).scrollTop() > 0) {
    $(".top_bar").addClass("shrink");
  } else {
    $(".top_bar").removeClass("shrink");
  }
});

// Dropdown Menu Links
$("#home_page").click(function () {
	if ($("#consultant_category_page").css("display") === "flex") {
		go_back(1);
	} else if ($("#results_page").css("display") === "flex") {
		go_back(2);
	}
});

$("#make_appointment").click(function() {
	$("html, body").animate( {
		scrollTop: $("#personal_details_form").offset().top - 200
	}, 150);
});

$("#contact_us").click(function() {
	$("html, body").animate( {
		scrollTop: $(document).height()
	}, 150);
});

//****************************************************************************************


// Checks if the Email and Confirm-Email are identical
const check_emails = function() {
	let eml = $("#email").val();
	let c_eml = $("#confirm_email").val();
	if (eml === c_eml) {
		return true;
	} else {
		alert("Oops! Your emails do not match, please re-enter details");
		$("#personal_details_form")[0].reset();
		return false;
	}
}
//****************************************************************************************

// Sending the Personal Details Form Info to PHP
$("#personal_details_form").on("submit", async function(event) {
	try {
		if (check_emails() == true){
			event.preventDefault();
			
			const form_data = new FormData(this);
	
			const response = await fetch(window.location.href, {
				method: "POST",
				body: form_data
			});
			const response_data = await response.text();
			console.log("Response from PHP:", response_data);
			$(".back_btn").toggleClass("disabled");
			next_page();
			$(".tab_content").css({"display": "none"});
			$("#schedule").css({"display": "flex"});
			$(".tab").removeClass("selected");
			$("#schedule_tab").addClass("selected");
			}
			
	} catch (error) {
		console.log('Error:', error);
	}
});
//****************************************************************************************

// Transitions to the Next Page
const next_page = function() {
	let page_list = $(".page");
	page_list.each(function(index) {
		if ($(this).css("display") === "flex") {
			$(this).fadeOut(300, function() {
				let next_page = $(this).next(".page");
				next_page.fadeIn(300, function() {
					next_page.css({"display": "flex"});
					window.scrollTo({
						top: 0,
						behaviour: "instant"
					});
				});
			});
			return false;
		}
	});
}

$("#get_results_button").click(function() {
	next_page();
});
//****************************************************************************************

// Transitions Back to a Previous Page
const go_back = function(num) {
	let page_list = $(".page");
	let pages_to_travel = num;
	let prev_page;
	page_list.each(function(index) {
		if ($(this).css("display") === "flex") {
			$(this).fadeOut(300, function() {
				if (pages_to_travel === 1){
					prev_page = $(this).prev(".page");
				} else if (pages_to_travel === 2) {
					prev_page = $("#welcome_page");
				}
				prev_page.fadeIn(300, function() {
					prev_page.css({"display": "flex"});
					window.scrollTo({
						top: 0,
						behaviour: "instant"
					});
				})
				reset_all();
				if (page_list.index(prev_page) === 0){
					$(".back_btn").toggleClass("disabled");
					$("#personal_details_form")[0].reset();
					if (pages_to_travel === 2){
						$("#results > div").last().remove();
						$("#closest").addClass("disabled");
					}
				} else if (page_list.index(prev_page) === 1) {
					$("#results > div").last().remove();
					$("#closest").addClass("disabled");
					$(".tab_content").css({"display": "none"});
					$("#schedule").css({"display": "flex"});
					$(".tab").removeClass("selected");
					$("#schedule_tab").addClass("selected");
				}
			})
		}
	})
}
//****************************************************************************************

// Transitions Back from the Results Page to the Welcome Page

// Opening/Closing Consultant Category Tabs
const open_tab = function(search_type){
	let inner_tabs = ['adult', 'paediatrics', 'other'];
	if (inner_tabs.includes(search_type)){
		$(".tab").removeClass("selected");
		$(".tab_content").css({"display": "none"});
		
		$("#specialities_tab").addClass("selected");
		$("#specialities").css({"display": "flex"});
		$("#" + search_type + "_tab").addClass("selected");
		$("#" + search_type).css({"display": "flex"});	
	} else {	
		$(".tab").removeClass("selected");
		$(".tab_content").css({"display": "none"});
		$("#" + search_type + "_tab").addClass("selected");
		$("#" + search_type).css({"display": "flex"});
		if(search_type === "specialities") {
			$("#adult_tab").addClass("selected");
			$("#adult").css({"display": "flex"});
		}
	}
}
//****************************************************************************************

// Toggles the 'Completed' Class on a Tab
const tab_complete = function(tab_id) {
	$("#" + tab_id).addClass("completed");
	next_tab(tab_id);
}

const reset_tab = function(tab) {
	$("#" + tab).removeClass("completed");
}
//****************************************************************************************

// Automatically moves to the Next Tab after one is Completed
const next_tab = function(tab_id) {
	var main_tabs, new_tab_id, new_content_id, click_event;
	main_tabs = $(".main_tab");
	main_tabs.each(function(index) {
		if ($(this).attr("id") === tab_id) {
			if (index < (main_tabs.length - 1)){
				new_tab_id = main_tabs.eq(index + 1).attr("id");
			} else {
				new_tab_id = main_tabs.eq(0).attr("id");
			}
			new_content_id = new_tab_id.split("_")[0].trim();
			open_tab(new_content_id);
		}
	});
};
//****************************************************************************************

// Enables the Submit Button when a Day is Selected
$(".day").click(function() {
	let selected_days = get_days();
	if (selected_days.length > 0){
		$("#schedule_button").prop("disabled", false);
	} else {
		$("#schedule_button").prop("disabled", true);
	}
});
//****************************************************************************************

// Initialises the Flatpickr Element
const calendar = flatpickr("#calendar", {
    mode: "multiple",
    inline: true,
    dateFormat: "Y-m-d",
    timezone: "Europe/London",
    minDate: "today",
    disable: [
    	function(date) {
      		return date.getDay() === 0 || date.getDay() === 6;
    	}
 	],
    onChange: function() {
    	check_selected_dates();
    }
});
//****************************************************************************************

// Enables the Submit Button when a Date is Selected
const check_selected_dates = function() {
    if (calendar.selectedDates.length > 0) {
    	$("#schedule_button").prop("disabled", false);
    } else {
    	$("#schedule_button").prop("disabled", true);
    }
}
//****************************************************************************************

// Gets All Selected Dates
const get_dates = function() {
	let selected_dates = calendar.selectedDates.map(date => {
		const uk_date = moment.tz(date, 'Europe/London').format("YYYY-MM-DD");
		return uk_date
	});
	return selected_dates;
}
//****************************************************************************************

// Gets All the Day Values that have been Selected

const get_days = function() {
	let selected = calendar.selectedDates.map(
	date => date.toLocaleDateString("en-GB", {weekday: "long"})
	);
	let day_to_value = {
  		Monday: "0", Tuesday: "1", Wednesday: "2", Thursday: "3", Friday: "4"
	};
	let selected_days = selected.map(day => day_to_value[day]);
	return selected_days;
}
//****************************************************************************************

// Resets the Schedule Tab Content
const reset_schedule = function() {
	calendar.clear();
	$("#schedule_button").prop("disabled", true);
	reset_tab("schedule_tab");
}
//****************************************************************************************

// Sending the Schedule Tab Info to PHP
$("#schedule_button").click(async function(event) {
	try {
		const selected_dates = get_dates();
		const selected_days = get_days();
		const form_data = new FormData();
		form_data.append("function", "store_dates_and_days");
		selected_dates.forEach(function(date){
			form_data.append("dates[]", date);
		});
		selected_days.forEach(function(day){
			form_data.append("days[]", day);
		});
		
		const response = await fetch(window.location.href, {
			method: "POST",
			body: form_data
		});
		const response_data = await response.text();
		console.log("Response from PHP:", response_data);
		tab_complete("schedule_tab");
		
	
	} catch (error) {
		console.log("Error", error);
	}
});
//****************************************************************************************

// Initialises the Google Maps Import
let map;
let marker;
let marker_placed = false;

async function get_map() {
	const default_loc = { lat: 52.7709 , lng: -1.2097 };
	const { Map } = await google.maps.importLibrary("maps")
	map = new Map(document.getElementById("map"), {
		zoom: 8.5,
		center: default_loc,
		mapId: "5cb9b5d97d5a7ab"
	});
	
	map.addListener("click", function(event){
		$("#location_button").prop("disabled", false);
		place_marker(event.latLng, "map_click");
	});
	$(".address_container > button").click(async function() {
		reset_marker();
		var geocoder = new google.maps.Geocoder();
		let address = $("#address").val();
		try {
			var address_location = await geocode_address(geocoder, address);
			await place_marker(address_location, "address");
			$("#location_button").prop("disabled", false);
		} catch (error) {
			alert("Oops! You have entered an invalid address");
		}
		$("#address").val("");
	})
}
//****************************************************************************************

// Returns the Coordinates for an Input Address
const geocode_address = async function(geocoder, address) {
	return new Promise((resolve, reject) => {
		geocoder.geocode({'address': address}, function(results, status) {
			if (status === 'OK') {
				var address_coords = results[0].geometry.location;
				resolve(address_coords);
			} else {
				reject(status);
			}
		});
	});
}
//****************************************************************************************

// Places a Marker on the Map
const place_marker = async function(loc, type){
	const {AdvancedMarkerElement} = await google.maps.importLibrary("marker")
	if (marker){
		marker.position = loc;
	} else {
		marker = new google.maps.marker.AdvancedMarkerElement({
			position: loc,
			map: map
		});
	}
	if (type === "address") {
		map.setCenter(loc);
	}
}
//****************************************************************************************

// Returns the Lat/Long Coordinates of the Marker
const get_location = function(mark) {
	let lat = mark.position.lat;
	let lng = mark.position.lng;
	return [lat,lng];
}
//****************************************************************************************

// Removes the Marker from the Map
const reset_marker = async function() {
	$("#closest").toggleClass("disabled");
	if (marker) {
		marker.map = null;
		marker = null;
		$("#location_button").prop("disabled", true);
		reset_tab("location_tab");
	}
}
//****************************************************************************************

//Sending the Location Tab Info to PHP
$("#location_button").click(async function(event) {
	try {
		const form_data = new FormData();
		form_data.append("function", "store_location");
		let [lat,lng] = get_location(marker);
		form_data.append("lng", lng);
		form_data.append("lat",lat);
		
		const response = await fetch(window.location.href, {
			method: "POST",
			body: form_data
		});
		const response_data = await response.text();
		console.log("Response from PHP:", response_data);
		tab_complete("location_tab");
		$("#closest").removeClass("disabled");
	
	} catch (error) {
		console.log("Error", error);
	}
});
//****************************************************************************************

//Updates the Min/Max Price Range Values
$("#min_price").on("input", function() {
	$("#price_range_button").prop("disabled", false);
	let min = parseInt($("#min_price").val());
	let max = parseInt($("#max_price").val());
	
	if (min > max - 10){
		$("#min_price").val(max - 10);
		$("#min_value").text("£" + (max - 10).toFixed(2));
	} else {
		$("#min_value").text("£" + (min).toFixed(2));
	}
});

$("#max_price").on("input", function() {
	$("#price_range_button").prop("disabled", false);
	let min = parseInt($("#min_price").val());
	let max = parseInt($("#max_price").val());
	
	if (max < min + 10){
		$("#max_price").val(min + 10);
		$("#max_value").text("£" + (min + 10).toFixed(2));
	} else {
		$("#max_value").text("£" + (max).toFixed(2));
	}
});
//****************************************************************************************

// Toggles when each Slider is Held Down and Released
$('#price_slider > input[type="range"]').on("mousedown", function() {
	$(this).addClass("held_down");
	if ($(this).attr("id") === "min_price") {
		$("#display_price p:first").addClass("held_down");
	} else {
		$("#display_price p:last").addClass("held_down");
	}
});

$('#price_slider > input[type="range"]').on("mouseup", function() {
	$(this).removeClass("held_down");
	$("#display_price p").removeClass("held_down");
});
//****************************************************************************************

// Resets the Fees Tab Content
const reset_prices = function() {
	$("#min_price").val(120.00);
	$("#min_value").text("£120.00");
	
	$("#max_price").val(220.00);
	$("#max_value").text("£220.00");
	
	$("#price_range_button").prop("disabled", true);
	reset_tab("fees_tab");
}
//****************************************************************************************

//Sending the Consultant Fees Tab Info to PHP
$("#price_range_button").click(async function(event) {
	try {
		
		const form_data = new FormData();
		form_data.append("function", "store_price");
		form_data.append("min_price", parseFloat($("#min_price").val()).toFixed(2));
		form_data.append("max_price", parseFloat($("#max_price").val()).toFixed(2));
		
		const response = await fetch(window.location.href, {
			method: "POST",
			body: form_data
		});
		const response_data = await response.text();
		console.log("Response from PHP:", response_data);
		tab_complete("fees_tab");
		
	} catch (error) {
		console.log("Error:", error);
	}
});
//****************************************************************************************

// Highlights the Currently Selected Star and all Stars before it
$(".star_label").hover(function() {
	$(this).prevAll(".star_label").addBack().addClass("highlighted");
}, function() {
	$(".star_label").removeClass("highlighted");
});

$(".star_label").click(function() {
	$(".star_label").removeClass("clicked");
	$(this).prevAll(".star_label").addBack().addClass("clicked");
	$("#star_review_button").prop("disabled", false);
});
//****************************************************************************************

// Returns the Highest Value Star that is Currently Selected
const get_star_level = function() {
	let all_stars = $(".star_label");
	let star_value = 0;
	
	all_stars.each(function(index) {
		if ($(this).hasClass("clicked")) {
			star_value = $(this).prev("input").val();	
		} else {
			return false;
		}
	});
	return star_value;
};
//****************************************************************************************

// Resets the Reviews Tab Content 
const reset_stars = function() {
	$(".star_label").removeClass("clicked");
	$("#star_review_button").prop("disabled", true);
	reset_tab("reviews_tab");
}
//****************************************************************************************

//Sending the Reviews Tab Info to PHP
$("#star_review_button").click(async function(event) {
	try {
		const form_data = new FormData();
		form_data.append("function", "store_stars");
		form_data.append("star_level", get_star_level());
		
		const response = await fetch(window.location.href, {
			method: "POST",
			body: form_data
		});
		const response_data = await response.text();
		console.log("Response from PHP:", response_data);
		tab_complete("reviews_tab");
		
	} catch (error) {
		console.log("Error", error);
	}
});
//****************************************************************************************

//Highlighting Selected Face Parts
$(".click_part, .other_img_text").hover(function(){
	if ($(this).hasClass("click_part")) {
		$(this).css({"filter": "grayscale(50%)", "filter": "sepia(50%)", "transform": "scale(1.2)"});
	}
	$("#affected_part_name").text(get_affected_name($(this).attr("id")));
},
function() {
	if ($(this).hasClass("click_part")) {
		$(this).css({"filter": "grayscale(0%)", "transform": "scale(1.0)"});
	}
	if (get_speciality() === "") {
		$("#affected_part_name").html("&nbsp;");
	} else {
		$("#affected_part_name").text(get_affected_name(get_speciality()));
	}
})
//****************************************************************************************

//Toggling the 'Selected' Class on Image Parts
$(".click_img, .other_img_text").click(function() {
	$(".click_img").removeClass("selected");
	$(".other_img_text").removeClass("selected");
	$(this).addClass("selected");
	$("#affected_part_name").text(get_affected_name($(this).parent().attr("id")));
	$("#specialities_button").prop("disabled", false);
})
//****************************************************************************************

// Returns the Name of the Speciality Currently Selected
const get_speciality = function() {
	let all_parts = $(".click_img, .other_img_text");
	let speciality = ""
	all_parts.each(function(index) {
		if ($(this).hasClass("selected")) {
			speciality = $(this).parent().attr("id");
		}
	});
	return speciality;
};
//****************************************************************************************

// Getting the Name of Selected Face Parts
const get_affected_name = function(id) {
	let container, result;
	result = "";
	if (id.includes("cancer")) {
		result += "Head & Neck Surgery(Cancer & Complex Surgeries)";
	} else if (id.includes("allergy")) {
		result += "Allergy(ENT-related allergic conditions)";
	} else {
		container = $("#" + id).closest(".face");
		if (container.attr("id").includes("kid")){
			result += "Paediatric ENT:";
		}
		if (id.includes("ear")){
			result += "Otology(Ear & Balance)"
		} else if (id.includes("nose")) {
			result += "Rhinology(Nose & Sinuses)"
		} else if (id.includes("throat")) {
			result += "Laryngology(Voice & Swallowing disorders)"
		} else if (id.includes("cancer")) {
			result += "Head & Neck Surgery(Cancer & Complex Surgeries)";
		} else if (id.includes("allergy")) {
			result += "Allergy(ENT-related allergic conditions)";
		}
	}
	return result;
}
//****************************************************************************************

// Resetting the Speciality Tab 
const reset_speciality = function() {
	$(".click_img").removeClass("selected");
	$(".other_img_text").removeClass("selected");
	$("#affected_part_name").html("&nbsp;");
	$("#specialities_button").prop("disabled", true);
	reset_tab("specialities_tab");
}
//****************************************************************************************

//Sending the Specialities Tab Info to PHP
$("#specialities_button").click(async function(event) {
	try {
		const form_data = new FormData();
		form_data.append("function", "store_speciality");
		let speciality_name = (get_affected_name(get_speciality())).split(/[: (]/)[0].trim();
		form_data.append("speciality", speciality_name);
		const response = await fetch(window.location.href, {
			method: "POST",
			body: form_data
		});
		const response_data = await response.text();
		console.log("Response from PHP:", response_data);
		tab_complete("specialities_tab");
	
	} catch (error) {
		console.log("Error", error);
	}
});
//****************************************************************************************

// Calls the Function to Reset All Data Currently Stored in the Session
const reset_all_sessions = async function() {
	try {
		const form_data = new FormData();
		form_data.append("function", "reset_all_sessions");
		const response = await fetch(window.location.href, {
			method: "POST",
			body: form_data
		});
		const response_data = await response.text();
		$("#table_container").html(response_data);
		$("#closest").addClass("disabled");
	} catch (error) {
		console.log("Error", error)
	}
}
//****************************************************************************************

// Resets all Data held in the Current Session and all Tab Content
const reset_all = function() {
	reset_all_sessions();
	reset_schedule();
	reset_marker();
	reset_prices();
	reset_stars();
	reset_speciality();
}
//****************************************************************************************

// Clears Tab Content along with the Relevant Data Stored in the Current Session
$(".clear_tab").click(async function(event) {
	try {		
		var tab_reset;
		const form_data = new FormData();
		if ($(this).attr("id").includes("schedule")) {
			tab_reset = "reset_schedule";
			reset_schedule();
		} else if ($(this).attr("id").includes("location")) {
			tab_reset = "reset_location";
			reset_marker();
		} else if ($(this).attr("id").includes("prices")) {
			tab_reset = "reset_price";
			reset_prices();
		} else if ($(this).attr("id").includes("stars")) {
			tab_reset = "reset_stars";
			reset_stars();
		} else if ($(this).attr("id").includes("speciality")) {
			tab_reset = "reset_speciality";
			reset_speciality();
		}
		form_data.append("function", tab_reset);
		const response = await fetch(window.location.href, {
			method: "POST",
			body: form_data
		});
		const response_data = await response.text();
		console.log("Response from PHP:", response_data);
	} catch (error) {
		console.log("Error", error);
	}
});
//****************************************************************************************

// Calling the PHP function to Display the Results in a Table
$("#get_results_button").click(async function(event) {
	try {
		const form_data = new FormData();
		form_data.append("function", "get_results");
		const response = await fetch(window.location.href, {
			method: "POST",
			body: form_data
		});
		const response_data = await response.text();
		$("#results").append(response_data);
	
	} catch (error) {
		console.log("Error", error);
	}
});
//****************************************************************************************

// Tells the PHP what Category to sort the Results Table by
const sort_items = async function(sort_type) {
	try {
		const form_data = new FormData();
		form_data.append("function", "store_sort_type");
		form_data.append("sort_type", sort_type);
		const response = await fetch(window.location.href, {
			method: "POST",
			body: form_data
		});
		const response_data = await response.text();
		$("#table_container").html(response_data);
	} catch (error) {
		console.log("Error", error);
	}
}
//****************************************************************************************

// Reset Sorting Type

//****************************************************************************************


// Sorting the Table of Results by the Distance from the Placed Marker to the Clinic Location
const sort_table = function() {
  	var table, rows, switching, i, x, y, shouldSwitch;
  	table = $("#results_table")[0];
  	switching = true;
  	while (switching) {
    	switching = false;
    	rows = table.rows;

    for (i = 1; i < (rows.length - 1); i++) {
      shouldSwitch = false;
      x = $(rows[i]).find("td").eq(5).text().trim();
      y = $(rows[i+1]).find("td").eq(5).text().trim();
      x_parts = x.split(":");
      y_parts = y.split(":");
      
      if (parseFloat(x_parts[1]) > parseFloat(y_parts[1])) {
        shouldSwitch = true;
        break;
      }
    }
    if (shouldSwitch) {
      rows[i].parentNode.insertBefore(rows[i + 1], rows[i]);
      switching = true;
    }
  }
}
//****************************************************************************************


</script>
<script async src="https://maps.googleapis.com/maps/api/js?key=AIzaSyBYVTwcqLqek7z5a-9GCrRHk7sQiwsXvTA&loading=async&callback=get_map">
</script>
</body>
</html>